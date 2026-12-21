<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_persists_a_hashed_password_and_starts_a_session(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Player One',
            'email' => 'PLAYER@example.com',
            'password' => 'arena-password',
            'password_confirmation' => 'arena-password',
        ]);

        $response->assertCreated()->assertJsonPath('user.name', 'Player One')
            ->assertJsonPath('user.email', 'player@example.com')
            ->assertJsonMissingPath('user.password')->assertJsonMissingPath('user.discord_id');
        $user = User::firstOrFail();
        $this->assertTrue(Hash::check('arena-password', $user->password));
        $this->assertAuthenticatedAs($user);
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_login_and_logout_protect_the_account_endpoint(): void
    {
        $user = User::factory()->create(['email' => 'player@example.com']);

        $this->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => 'PLAYER@example.com', 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.id', $user->id);
        $this->postJson('/api/logout')->assertNoContent();
        $this->assertGuest('web');
        Auth::forgetGuards();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_incorrect_password_and_validation_errors_are_localized(): void
    {
        User::factory()->create(['email' => 'player@example.com']);
        $this->withHeader('Accept-Language', 'pl')
            ->postJson('/api/login', ['email' => 'player@example.com', 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Adres e-mail lub hasło są nieprawidłowe.');

        $this->withHeader('Accept-Language', 'en')
            ->postJson('/api/login', ['email' => 'player@example.com', 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'The email or password is incorrect.');

        $this->withHeader('Accept-Language', 'pl')->postJson('/api/register', [
            'name' => 'Player',
            'email' => 'new@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_duplicate_email_is_rejected_regardless_of_case(): void
    {
        User::factory()->create(['email' => 'player@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Another player',
            'email' => 'PLAYER@example.com',
            'password' => 'arena-password',
            'password_confirmation' => 'arena-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_password_byte_limit_handles_unicode_without_a_server_error(): void
    {
        $password = str_repeat('ż', 40);
        $this->postJson('/api/register', [
            'name' => 'Player', 'email' => 'player@example.com',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_csrf_protection_is_active_outside_the_test_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->postJson('/api/login', [
            'email' => 'player@example.com', 'password' => 'password',
        ])->assertStatus(419);
    }

    public function test_guest_cannot_read_another_account(): void
    {
        User::factory()->create();

        $this->getJson('/api/user')->assertUnauthorized()->assertJsonMissingPath('user');
    }

    public function test_catalog_and_discord_availability_are_public(): void
    {
        $this->seed();
        $this->seed();
        $this->getJson('/api/catalog')->assertOk()
            ->assertJsonCount(14, 'teams')->assertJsonCount(9, 'matches')
            ->assertJsonPath('teams.0.demo', true)->assertJsonPath('standings.-2.0.points', 6)
            ->assertJsonCount(3, 'games')->assertJsonCount(4, 'competitions')
            ->assertJsonPath('competitions.0.name', 'Midnight Masters');
        $this->getJson('/api/auth/config')->assertOk()->assertJsonPath('discord_enabled', false);
    }
}
