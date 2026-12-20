<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_cannot_grant_privileges_and_cli_promotes_only_an_existing_user(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Player', 'email' => 'user@example.com', 'password' => 'password',
            'password_confirmation' => 'password', 'is_admin' => true,
        ])->assertCreated()->assertJsonPath('user.is_admin', false);
        $this->getJson('/api/admin')->assertForbidden();
        $this->patchJson('/api/admin/users/1', ['is_blocked' => true])->assertForbidden();
        $this->patchJson('/api/admin/teams/1', ['is_blocked' => true])->assertForbidden();

        $this->artisan('arena:admin missing@example.com')->assertFailed();
        $this->assertDatabaseCount('users', 1);
        $this->artisan('arena:admin USER@example.com')->assertSuccessful();
        Auth::forgetGuards();
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.is_admin', true);
        $this->getJson('/api/admin')->assertOk()
            ->assertJsonPath('users.0.is_admin', true)->assertJsonPath('users.0.is_blocked', false)
            ->assertJsonMissingPath('users.0.password')->assertJsonMissingPath('users.0.discord_id')
            ->assertJsonStructure(['teams', 'registrations', 'logs']);
    }

    public function test_blocked_account_cannot_use_an_existing_session_or_log_in_until_restored(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $player = User::factory()->create();
        $credentials = ['email' => $player->email, 'password' => 'password'];
        $this->actingAs($admin, 'web');
        $this->patchJson("/api/admin/users/$admin->id", ['is_blocked' => true])->assertForbidden();
        $this->patchJson("/api/admin/users/$player->id", ['is_blocked' => true])->assertNoContent();

        Auth::forgetGuards();
        $this->actingAs($player->fresh(), 'web')->getJson('/api/community')->assertUnauthorized();
        $this->assertGuest('web');
        $this->postJson('/api/login', $credentials)->assertUnprocessable();
        $this->assertGuest('web');

        Auth::forgetGuards();
        $this->actingAs($admin, 'web')->patchJson("/api/admin/users/$player->id", ['is_blocked' => false])->assertNoContent();
        Auth::forgetGuards();
        $this->postJson('/api/login', $credentials)->assertOk()->assertJsonPath('user.is_admin', false);
    }

    public function test_team_block_hides_invitations_and_prevents_joining_until_restored(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $player = User::factory()->create();
        $this->actingAs($admin, 'web');
        $team = $this->postJson('/api/teams', [
            'name' => 'Eagles', 'game_id' => 'cs2', 'tag' => 'EGL',
        ])->assertCreated()->json('team.id');
        $this->postJson("/api/teams/$team/invitations", ['user_id' => $player->id])->assertNoContent();
        $invitation = DB::table('invitations')->value('id');
        $this->patchJson("/api/admin/teams/$team", ['is_blocked' => true])->assertNoContent();
        $this->postJson("/api/teams/$team/invitations", ['user_id' => $player->id])->assertForbidden();
        $this->getJson('/api/admin')->assertJsonPath('teams.0.is_blocked', true);

        Auth::forgetGuards();
        $this->actingAs($player, 'web')->getJson('/api/community')->assertJsonCount(0, 'invitations');
        $this->postJson("/api/invitations/$invitation/accept")->assertForbidden();
        $this->postJson("/api/follows/teams/$team")->assertNotFound();

        Auth::forgetGuards();
        $this->actingAs($admin, 'web')->patchJson("/api/admin/teams/$team", ['is_blocked' => false])->assertNoContent();
        Auth::forgetGuards();
        $this->actingAs($player, 'web')->postJson("/api/invitations/$invitation/accept")->assertNoContent();
    }

    public function test_admin_logs_show_only_the_latest_hundred_records(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        DB::table('activity_logs')->insert(array_fill(0, 101, [
            'action' => 'POST /api/login', 'user_id' => $admin->id, 'created_at' => now(),
        ]));
        $this->actingAs($admin, 'web')->getJson('/api/admin')
            ->assertOk()->assertJsonCount(100, 'logs')->assertJsonPath('logs.0.id', 101)
            ->assertJsonPath('logs.99.id', 2);
    }
}
