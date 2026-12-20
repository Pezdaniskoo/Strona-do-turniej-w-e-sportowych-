<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CommunityTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function team(User $captain, string $name = 'Eagles'): int
    {
        $this->signIn($captain);

        return $this->postJson('/api/teams', [
            'name' => $name, 'tag' => 'eg', 'game_id' => 'cs2',
        ])->assertCreated()->json('team.id');
    }

    public function test_new_team_has_its_creator_as_captain_and_a_public_logo(): void
    {
        Storage::fake('local');
        $captain = User::factory()->create();
        $this->postJson('/api/teams')->assertUnauthorized();
        $this->signIn($captain);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $id = $this->postJson('/api/teams', [
            'name' => 'Tigers', 'tag' => 'tgr', 'game_id' => 'cs2',
            'logo' => UploadedFile::fake()->createWithContent('team.png', $png),
            'captain_id' => 999, 'is_blocked' => true,
        ])->assertCreated()->assertJsonPath('team.tag', 'TGR')
            ->assertJsonPath('team.captain_id', $captain->id)->assertJsonMissingPath('team.logo')
            ->json('team.id');
        $this->assertDatabaseHas('team_members', ['team_id' => $id, 'user_id' => $captain->id]);

        Auth::forgetGuards();
        $this->assertGuest('web');
        $this->get("/api/teams/$id/logo")->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertStreamedContent($png);
        $this->getJson('/api/catalog')->assertJsonPath('teams.0.logo_url', fn ($url) => str_starts_with($url, "/api/teams/$id/logo?v="))
            ->assertJsonMissingPath('teams.0.logo')->assertJsonMissingPath('teams.0.roster.0.email');
    }

    public function test_invalid_team_and_fake_image_are_rejected(): void
    {
        $this->signIn(User::factory()->create());
        $this->withHeader('Accept-Language', 'pl')->postJson('/api/teams', [
            'tag' => '??', 'game_id' => 'wrong',
            'logo' => UploadedFile::fake()->createWithContent('team.png', '<svg></svg>'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'game_id', 'tag', 'logo'])
            ->assertJsonPath('errors.game_id.0', 'Wybierz grę z listy.');
        $this->assertDatabaseCount('teams', 0);
    }

    public function test_only_captain_invites_and_only_recipient_can_join_or_decline(): void
    {
        $captain = User::factory()->create();
        $player = User::factory()->create(['email' => 'player@example.com']);
        $team = $this->team($captain);
        $invite = "/api/teams/$team/invitations";
        $this->postJson($invite, ['user_id' => $captain->id])->assertUnprocessable();
        $this->postJson($invite, ['email' => 'PLAYER@example.com'])->assertNoContent();
        $this->postJson($invite, ['user_id' => $player->id])->assertUnprocessable();
        $this->getJson('/api/community')->assertJsonCount(0, 'invitations');

        $this->signIn($player);
        $this->postJson($invite, ['user_id' => $player->id])->assertForbidden();
        $id = $this->getJson('/api/community')->assertOk()->assertJsonPath('invitations.0.team_name', 'Eagles')
            ->json('invitations.0.id');
        $this->signIn(User::factory()->create());
        $this->postJson("/api/invitations/$id/accept")->assertNotFound();
        $this->postJson("/api/invitations/$id/decline")->assertNotFound();

        $this->signIn($player);
        $this->postJson("/api/invitations/$id/accept")->assertNoContent();
        $this->postJson("/api/invitations/$id/accept")->assertNotFound();
        $this->assertDatabaseHas('team_members', ['team_id' => $team, 'user_id' => $player->id]);
        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_player_without_email_can_decline_a_personal_invitation(): void
    {
        $player = User::factory()->create(['email' => null]);
        $team = $this->team(User::factory()->create());
        $this->postJson("/api/teams/$team/invitations", ['user_id' => $player->id])->assertNoContent();

        $this->signIn($player);
        $id = $this->getJson('/api/community')->json('invitations.0.id');
        $this->postJson("/api/invitations/$id/decline")->assertNoContent();
        $this->assertDatabaseCount('invitations', 0);
        $this->assertDatabaseCount('team_members', 1);
    }

    public function test_player_cannot_join_two_teams_registered_for_the_same_competition(): void
    {
        $player = User::factory()->create();
        $first = $this->team($player);
        $second = $this->team(User::factory()->create(), 'Bears');
        $this->postJson("/api/teams/$second/invitations", ['user_id' => $player->id])->assertNoContent();

        $competition = DB::table('competitions')->insertGetId([
            'name' => 'Summer', 'organizer_id' => $player->id, 'game_id' => 'cs2', 'format' => 'league',
            'registration_starts_at' => now(), 'registration_ends_at' => now()->addDay(),
            'starts_at' => now()->addDays(2), 'min_teams' => 2, 'max_teams' => 4,
        ]);
        foreach ([$first, $second] as $team) {
            DB::table('registrations')->insert(['competition_id' => $competition, 'team_id' => $team, 'created_at' => now()]);
        }

        $this->signIn($player);
        $id = $this->getJson('/api/community')->json('invitations.0.id');
        $this->postJson("/api/invitations/$id/accept")->assertUnprocessable()->assertJsonValidationErrors('team_id');
        $this->assertDatabaseCount('team_members', 2);
        DB::table('competitions')->where('id', $competition)->update(['status' => 'finished']);
        $this->postJson("/api/invitations/$id/accept")->assertNoContent();
    }

    public function test_follows_are_personal_idempotent_and_limited_to_valid_entries(): void
    {
        $this->seed();
        $player = User::factory()->create();
        $team = $this->team($player);
        $this->postJson("/api/follows/teams/$team")->assertNoContent();
        $this->postJson("/api/follows/teams/$team")->assertNoContent();
        $this->postJson('/api/follows/competitions/-1')->assertNoContent();
        $this->postJson('/api/follows/users/1')->assertNotFound();
        $this->postJson('/api/follows/teams/-999')->assertNotFound();
        $this->postJson('/api/follows/competitions/999')->assertNotFound();

        $this->signIn(User::factory()->create());
        $this->getJson('/api/community')->assertJsonPath('following.teams', []);
        $this->deleteJson("/api/follows/teams/$team")->assertNoContent();
        $this->signIn($player);
        $this->getJson('/api/community')->assertJsonPath('following.teams', [$team])
            ->assertJsonPath('following.competitions', [-1]);
        $this->deleteJson("/api/follows/teams/$team")->assertNoContent();
        $this->getJson('/api/community')->assertJsonPath('following.teams', []);
    }
}
