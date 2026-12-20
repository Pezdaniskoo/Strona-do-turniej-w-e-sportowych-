<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $captain;
    private int $id;
    private string $url;
    private array $profile = ['name' => 'Eagles', 'tag' => 'EG', 'game_id' => 'cs2'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->captain = User::factory()->create();
        $this->id = $this->loginAs($this->captain)->postJson('/api/teams', $this->profile)
            ->assertCreated()->json('team.id');
        $this->url = "/api/teams/$this->id";
    }

    private function loginAs(User $user): self
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function addPlayer(): User
    {
        $player = User::factory()->create();
        DB::table('team_members')->insert(['team_id' => $this->id, 'user_id' => $player->id]);

        return $player;
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('team.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        ));
    }

    public function test_captain_can_update_profile_and_keep_replace_or_remove_logo(): void
    {
        $profile = ['name' => 'Red Eagles', 'tag' => 'eg2', 'game_id' => 'lol'];
        $this->postJson($this->url, $profile + ['captain_id' => 999, 'is_blocked' => true, 'logo' => $this->png()])
            ->assertNoContent();
        $this->assertDatabaseHas('teams', [
            'id' => $this->id, 'name' => 'Red Eagles', 'tag' => 'EG2', 'game_id' => 'lol',
            'captain_id' => $this->captain->id, 'is_blocked' => false,
        ]);
        $disk = Storage::disk('local');
        $old = DB::table('teams')->find($this->id)->logo;
        $this->postJson($this->url, $profile)->assertNoContent();
        $disk->assertExists($old);
        $this->postJson($this->url, $profile + ['logo' => $this->png(), 'remove_logo' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('logo');
        $disk->assertExists($old);
        $this->postJson($this->url, $profile + ['logo' => $this->png()])->assertNoContent();
        $disk->assertMissing($old);
        $this->get("$this->url/logo")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->postJson($this->url, $profile + ['remove_logo' => '1'])->assertNoContent();
        $this->get("$this->url/logo")->assertNotFound();
        $this->assertSame([], $disk->allFiles());
    }

    public function test_members_cannot_edit_the_team_or_remove_others_and_captain_cannot_leave(): void
    {
        $player = $this->addPlayer();
        $other = $this->addPlayer();
        $this->loginAs($player)->postJson($this->url, $this->profile)->assertForbidden();
        $this->deleteJson("$this->url/members/$other->id")->assertForbidden();
        $this->deleteJson("$this->url/members/{$this->captain->id}")->assertForbidden();
        $this->deleteJson("$this->url/members/$player->id")->assertNoContent();
        $this->assertDatabaseMissing('team_members', ['team_id' => $this->id, 'user_id' => $player->id]);

        $this->loginAs($this->captain)->deleteJson("$this->url/members/{$this->captain->id}")->assertForbidden();
        $this->deleteJson("$this->url/members/$player->id")->assertNotFound();
        $this->postJson('/api/teams/-1', $this->profile)->assertNotFound();
        $this->deleteJson("/api/teams/-1/members/$other->id")->assertNotFound();
        DB::table('teams')->where('id', $this->id)->update(['is_blocked' => true]);
        $this->postJson($this->url, $this->profile)->assertForbidden();
        $this->deleteJson("$this->url/members/$other->id")->assertForbidden();
        $this->assertDatabaseHas('team_members', ['team_id' => $this->id, 'user_id' => $other->id]);
    }

    public function test_registrations_keep_the_game_and_removed_players_lose_private_discussion_access(): void
    {
        $player = $this->addPlayer();
        $rival = User::factory()->create();
        $opponent = $this->loginAs($rival)->postJson('/api/teams', ['name' => 'Tigers'] + $this->profile)
            ->assertCreated()->json('team.id');
        $id = $this->postJson('/api/competitions', [
            'name' => 'Winter Series', 'game_id' => 'cs2', 'format' => 'league',
            'registration_starts_at' => now()->subHour()->toISOString(),
            'registration_ends_at' => now()->addHour()->toISOString(),
            'starts_at' => now()->addHour()->toISOString(),
            'min_teams' => 2, 'max_teams' => 4,
        ])->assertCreated()->json('id');
        $event = "/api/competitions/$id";
        $this->postJson("$event/registrations", ['team_id' => $opponent])->assertNoContent();
        $this->loginAs($this->captain)->postJson("$event/registrations", ['team_id' => $this->id])->assertNoContent();
        $changeGame = ['game_id' => 'lol'] + $this->profile;
        $this->postJson($this->url, $changeGame + ['logo' => $this->png()])->assertJsonValidationErrors('game_id');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->postJson($this->url, ['tag' => 'EGL'] + $this->profile)->assertNoContent();

        $this->travel(2)->hours();
        $this->loginAs($rival)->postJson("$event/start")->assertNoContent();
        $matchId = DB::table('matches')->where('competition_id', $id)->value('id');
        $match = "/api/matches/$matchId";
        $this->postJson("$match/comments", ['body' => 'Scoreboard', 'attachment' => $this->png()])->assertNoContent();
        $file = $this->loginAs($player)->getJson("$match/comments")->assertOk()->json('comments.0.attachment_url');
        $this->get($file)->assertOk();
        $this->loginAs($this->captain)->deleteJson("$this->url/members/$player->id")->assertNoContent();
        $this->loginAs($player)->getJson("$match/comments")->assertForbidden();
        $this->get($file)->assertForbidden();
        $this->postJson("$match/comments", ['body' => 'Scoreboard'])->assertForbidden();

        $this->loginAs($rival)->postJson("$match/report", ['score_a' => 1, 'score_b' => 0])->assertNoContent();
        $this->loginAs($this->captain)->postJson("$match/approve")->assertNoContent();
        $this->postJson($this->url, $changeGame)->assertJsonValidationErrors('game_id');
        $this->assertDatabaseHas('teams', ['id' => $this->id, 'game_id' => 'cs2', 'tag' => 'EGL']);
    }
}
