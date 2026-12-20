<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_successful_changes_advance_the_public_revision_without_private_content(): void
    {
        $player = User::factory()->create();
        $this->actingAs($player)->getJson('/api/catalog')->assertJsonPath('revision', 0);
        $this->postJson('/api/teams', [])->assertUnprocessable();
        $this->getJson('/api/catalog')->assertJsonPath('revision', 0);
        $this->postJson('/api/teams', ['game_id' => 'cs2', 'tag' => 'QA', 'name' => 'QA Players'])->assertCreated();
        $this->getJson('/api/catalog')->assertJsonPath('revision', 1)
            ->assertJsonMissing(['email' => $player->email])->assertJsonMissingPath('logs');
        $this->assertDatabaseHas('activity_logs', ['user_id' => $player->id, 'action' => 'POST /api/teams']);
    }

    public function test_follows_are_logged_without_refreshing_the_catalog_or_exposing_demo_accounts(): void
    {
        $this->seed();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->postJson('/api/follows/teams/-1')->assertNoContent();
        $this->getJson('/api/catalog')->assertJsonPath('revision', 0);
        $this->getJson('/api/admin')->assertOk()->assertJsonCount(1, 'users')
            ->assertJsonCount(0, 'teams')->assertJsonCount(0, 'registrations')
            ->assertJsonPath('logs.0.action', 'POST /api/follows/teams/-1');
    }

    public function test_discord_callback_does_not_store_authorization_parameters_in_logs(): void
    {
        $this->get('/auth/discord/callback?code=private&state=secret')->assertRedirect();
        $this->assertSame('Discord login failed', DB::table('activity_logs')->value('action'));
    }
}
