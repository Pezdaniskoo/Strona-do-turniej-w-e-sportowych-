<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompetitionTest extends TestCase
{
    use RefreshDatabase;

    private User $organizer;
    private array $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->organizer = User::factory()->create();
        $this->event = [
            'name' => 'Winter Series', 'game_id' => 'cs2', 'format' => 'league',
            'registration_starts_at' => now()->toISOString(),
            'registration_ends_at' => now()->addHour()->toISOString(),
            'starts_at' => now()->addHour()->setTimezone('Europe/Warsaw')->toIso8601String(),
            'min_teams' => 2, 'max_teams' => 8,
        ];
    }

    private function loginAs(User $user): self
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function createCompetition(array $options = []): string
    {
        $id = $this->loginAs($this->organizer)->postJson('/api/competitions', $options + $this->event)
            ->assertCreated()->json('id');

        return "/api/competitions/{$id}";
    }

    private function team(User $captain, string $game = 'cs2'): int
    {
        return $this->loginAs($captain)->postJson('/api/teams', [
            'name' => 'Team '.(DB::table('teams')->count() + 1), 'tag' => 'TAG', 'game_id' => $game,
        ])->assertCreated()->json('team.id');
    }

    private function launch(array $captains, array $options = []): string
    {
        $url = $this->createCompetition($options);
        foreach ($captains as $captain) {
            $id = $this->team($captain);
            $this->postJson("$url/registrations", ['team_id' => $id])->assertNoContent();
        }
        $this->travel(1)->hours();
        $this->loginAs($this->organizer)->postJson("$url/start")->assertNoContent();

        return $url;
    }

    public function test_creation_rejects_bad_dates_games_limits_and_scoring(): void
    {
        $this->postJson('/api/competitions', $this->event)->assertUnauthorized();
        $this->loginAs($this->organizer)->postJson('/api/competitions', [
            'game_id' => 'other', 'format' => 'groups', 'min_teams' => 8, 'max_teams' => 4,
            'starts_at' => 'tomorrow', 'loss_points' => -1,
        ] + $this->event)->assertJsonValidationErrors(['game_id', 'format', 'max_teams', 'starts_at', 'loss_points']);

        foreach ([
            ['registration_ends_at' => now()->toISOString()],
            ['registration_starts_at' => now()->addHours(2)->toISOString()],
            ['starts_at' => now()->addMinutes(30)->toISOString()],
        ] as $invalid) {
            $this->postJson('/api/competitions', $invalid + $this->event)->assertJsonValidationErrors('registration_ends_at');
        }
        $this->postJson('/api/competitions', ['draw_points' => 4] + $this->event)->assertJsonValidationErrors('draw_points');
        $this->assertDatabaseCount('competitions', 0);
    }

    public function test_registration_enforces_window_capacity_captain_game_and_roster_rules(): void
    {
        [$alice, $bob, $carol] = User::factory()->count(3)->create();
        $a = $this->team($alice);
        $b = $this->team($bob);
        $c = $this->team($carol);
        $other = $this->team($carol, 'lol');
        $url = $this->createCompetition(['registration_starts_at' => now()->addMinute()->toISOString(), 'max_teams' => 2]);
        $register = "$url/registrations";

        $this->loginAs($alice)->postJson($register, ['team_id' => $a])->assertConflict();
        $this->travel(1)->minutes();
        $this->postJson($register, ['team_id' => $b])->assertForbidden();
        $this->postJson($register, ['team_id' => $a])->assertNoContent();
        $this->postJson($register, ['team_id' => $a])->assertConflict();
        $this->loginAs($carol)->deleteJson("$register/$a")->assertForbidden();
        $this->postJson($register, ['team_id' => $other])->assertUnprocessable();
        DB::table('team_members')->insert(['team_id' => $c, 'user_id' => $alice->id]);
        $this->withHeader('Accept-Language', 'pl')->postJson($register, ['team_id' => $c])
            ->assertConflict()->assertJsonPath('message', 'Gracz może reprezentować tylko jedną drużynę w tych rozgrywkach.');

        DB::table('teams')->where('id', $b)->update(['is_blocked' => true]);
        $this->loginAs($bob)->postJson($register, ['team_id' => $b])->assertForbidden();
        DB::table('teams')->where('id', $b)->update(['is_blocked' => false]);
        $this->postJson($register, ['team_id' => $b])->assertNoContent();
        $this->deleteJson("$register/$b")->assertNoContent();
        $this->postJson($register, ['team_id' => $b])->assertNoContent();
        $this->loginAs($carol)->withHeader('Accept-Language', 'en')->postJson($register, ['team_id' => $c])
            ->assertConflict()->assertJsonPath('message', 'All places have been taken.');

        $this->loginAs($this->organizer)->postJson("$url/start")->assertConflict();
        $this->travel(59)->minutes();
        $this->loginAs($bob)->deleteJson("$register/$b")->assertConflict();
        $this->postJson("$url/start")->assertForbidden();
        $this->loginAs($this->organizer)->deleteJson("$register/$b")->assertNoContent();
        $this->loginAs($bob)->postJson($register, ['team_id' => $b])->assertConflict();
        $this->loginAs($this->organizer)->postJson("$url/start")->assertConflict();
        $this->assertDatabaseCount('matches', 0);
    }

    public function test_blocked_entrants_do_not_prevent_other_signups_but_must_be_cleared_before_launch(): void
    {
        [$alice, $bob, $carol, $player] = User::factory()->count(4)->create();
        $a = $this->team($alice);
        $b = $this->team($bob);
        $c = $this->team($carol);
        $url = $this->createCompetition();
        DB::table('team_members')->insert(['team_id' => $a, 'user_id' => $player->id]);
        $this->loginAs($alice)->postJson("$url/registrations", ['team_id' => $a])->assertNoContent();

        DB::table('users')->where('id', $player->id)->update(['is_blocked' => true]);
        $this->loginAs($bob)->postJson("$url/registrations", ['team_id' => $b])->assertNoContent();
        DB::table('teams')->where('id', $b)->update(['is_blocked' => true]);
        $this->loginAs($carol)->postJson("$url/registrations", ['team_id' => $c])->assertNoContent();

        $this->travel(1)->hours();
        $this->loginAs($this->organizer)->postJson("$url/start")->assertConflict();
        DB::table('teams')->where('id', $b)->update(['is_blocked' => false]);
        $this->postJson("$url/start")->assertConflict();
        $this->assertDatabaseCount('matches', 0);
        $this->deleteJson("$url/registrations/$a")->assertNoContent();
        $this->postJson("$url/start")->assertNoContent();
        $this->assertDatabaseCount('matches', 1);
    }

    public function test_a_blocked_player_on_the_applying_roster_prevents_registration(): void
    {
        $captain = User::factory()->create();
        $team = $this->team($captain);
        $player = User::factory()->create(['is_blocked' => true]);
        DB::table('team_members')->insert(['team_id' => $team, 'user_id' => $player->id]);
        $url = $this->createCompetition();
        $this->loginAs($captain)->postJson("$url/registrations", ['team_id' => $team])->assertConflict();
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_an_extension_can_reopen_signups_and_move_the_start_only_if_necessary(): void
    {
        [$alice, $bob] = User::factory()->count(2)->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $a = $this->team($alice);
        $b = $this->team($bob);
        $start = now()->addHours(3);
        $url = $this->createCompetition(['starts_at' => $start->toISOString()]);
        $later = ['registration_ends_at' => now()->addHours(2)->toISOString()];
        $this->loginAs($alice)->postJson("$url/registrations", ['team_id' => $a])->assertNoContent();
        $this->postJson("$url/extend", $later)->assertForbidden();
        $this->loginAs($this->organizer)->postJson("$url/extend", $later)->assertNoContent();
        $this->assertDatabaseHas('competitions', [
            'registration_ends_at' => now()->addHours(2)->toDateTimeString(),
            'starts_at' => $start->toDateTimeString(),
        ]);
        foreach (['tomorrow', now()->addMinute()->toISOString(), $later['registration_ends_at']] as $invalid) {
            $this->postJson("$url/extend", ['registration_ends_at' => $invalid])
                ->assertJsonValidationErrors('registration_ends_at');
        }

        $this->travel(4)->hours();
        $this->loginAs($bob)->postJson("$url/registrations", ['team_id' => $b])->assertConflict();
        $this->loginAs($admin)->postJson("$url/extend", ['registration_ends_at' => $start->toISOString()])
            ->assertJsonValidationErrors('registration_ends_at');
        $newStart = now()->addHour()->setTimezone('Europe/Warsaw')->toIso8601String();
        $this->postJson("$url/extend", ['registration_ends_at' => $newStart])->assertNoContent();
        $this->postJson("$url/start")->assertConflict();
        $this->loginAs($bob)->postJson("$url/registrations", ['team_id' => $b])->assertNoContent();
        $this->travel(1)->hours();
        $this->loginAs($admin)->postJson("$url/start")->assertNoContent();
        $this->assertDatabaseHas('matches', ['scheduled_at' => now()->toDateTimeString()]);
        $this->postJson("$url/extend", ['registration_ends_at' => now()->addDay()->toISOString()])->assertConflict();
    }

    public function test_demo_ids_cannot_be_used_for_competition_or_match_changes(): void
    {
        $this->seed();
        $url = $this->createCompetition();
        $this->loginAs(User::factory()->create(['is_admin' => true]));
        $this->postJson("$url/registrations", ['team_id' => -1])->assertJsonValidationErrors('team_id');
        $this->deleteJson("$url/registrations/-1")->assertNotFound();
        $this->postJson('/api/competitions/-1/extend')->assertNotFound();
        $this->postJson('/api/competitions/-1/start')->assertNotFound();
        $this->postJson('/api/matches/-1/report')->assertNotFound();
        $this->postJson('/api/matches/-1/comments')->assertNotFound();
    }

    public function test_public_schedule_limit_reserves_the_final_before_both_semifinals_finish(): void
    {
        $league = $this->createCompetition();
        $cup = $this->createCompetition(['format' => 'cup']);
        $ids = [];
        foreach (User::factory()->count(4)->create() as $captain) {
            $ids[] = $team = $this->team($captain);
            $this->postJson("$league/registrations", ['team_id' => $team])->assertNoContent();
            $this->postJson("$cup/registrations", ['team_id' => $team])->assertNoContent();
        }

        $history = DB::table('competitions')->insertGetId($this->event + [
            'organizer_id' => $this->organizer->id, 'status' => 'finished',
        ]);
        foreach (array_chunk(range(1, 2997), 100) as $rounds) {
            DB::table('matches')->insert(array_map(fn ($round) => [
                'competition_id' => $history, 'team_a_id' => $ids[0], 'team_b_id' => $ids[1],
                'scheduled_at' => now(), 'round' => $round, 'slot' => 1,
            ], $rounds));
        }

        $this->travel(1)->hours();
        $this->app->detectEnvironment(fn () => 'production');
        $this->loginAs($this->organizer)->withHeader('Sec-Fetch-Site', 'same-origin');
        $this->postJson("$league/start")->assertConflict();
        $this->postJson("$cup/start")->assertNoContent();
        $this->assertDatabaseCount('matches', 2999);
        foreach (array_slice($ids, 2) as $id) {
            $this->deleteJson("$league/registrations/$id")->assertNoContent();
        }
        $this->postJson("$league/start")->assertConflict()->assertJsonPath('message', __('limits.matches', ['max' => 3000]));
        $this->assertDatabaseHas('competitions', ['format' => 'league', 'status' => 'registration']);
    }

    public function test_league_pending_and_disputed_scores_do_not_count_until_resolved(): void
    {
        [$alice, $bob, $outsider] = User::factory()->count(3)->create();
        $url = $this->launch([$alice, $bob], ['win_points' => 5, 'draw_points' => 2, 'loss_points' => 1]);
        $this->postJson("$url/start")->assertConflict();
        $this->deleteJson("$url/registrations/1")->assertConflict();
        $this->assertDatabaseCount('matches', 1);
        $this->assertDatabaseHas('matches', ['scheduled_at' => now()->toDateTimeString()]);
        $match = '/api/matches/'.DB::table('matches')->value('id');
        $scores = ['score_a' => 5, 'score_b' => 1];
        $this->loginAs($outsider)->postJson("$match/report", $scores)->assertForbidden();
        $this->loginAs($alice)->postJson("$match/report", ['score_a' => -1, 'score_b' => 1000])->assertUnprocessable();
        $this->postJson("$match/report", ['score_a' => true, 'score_b' => 0])->assertUnprocessable();
        $this->postJson("$match/report", $scores)->assertNoContent();
        $this->postJson("$match/report", $scores)->assertConflict();
        $this->postJson("$match/approve")->assertForbidden();
        $this->postJson("$match/dispute")->assertForbidden();
        $this->getJson('/api/catalog')->assertJsonPath('standings.1.0.played', 0);

        $this->loginAs($bob)->postJson("$match/dispute")->assertNoContent();
        $this->postJson("$match/approve")->assertConflict();
        $this->postJson("$match/resolve", $scores)->assertForbidden();
        $this->getJson('/api/catalog')->assertJsonPath('standings.1.0.points', 0)->assertJsonPath('teams.0.wins', 0);
        $this->loginAs($this->organizer)->postJson("$match/resolve", ['score_a' => 1, 'score_b' => 2])->assertNoContent();
        $this->postJson("$match/resolve", $scores)->assertConflict();
        $this->getJson('/api/catalog')->assertJsonPath('competitions.0.status', 'finished')
            ->assertJsonPath('standings.1.0.team_id', 2)->assertJsonPath('standings.1.0.points', 5)
            ->assertJsonPath('standings.1.1.points', 1)->assertJsonPath('teams.0.wins', 1)
            ->assertJsonPath('teams.1.losses', 1);
    }

    public function test_an_admin_organizing_and_playing_cannot_confirm_their_own_draw(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->organizer = User::factory()->create(['is_admin' => true]);
        $this->launch([$admin, $this->organizer], ['draw_points' => 2]);
        $match = '/api/matches/'.DB::table('matches')->value('id');
        $this->postJson("$match/report", ['score_a' => 0, 'score_b' => 0])->assertNoContent();
        $this->postJson("$match/approve")->assertForbidden();
        $this->loginAs($admin)->postJson("$match/approve")->assertNoContent();
        $this->getJson('/api/catalog')->assertJsonPath('standings.1.0.draws', 1)
            ->assertJsonPath('standings.1.1.points', 2)->assertJsonPath('teams.0.wins', 0);
    }

    public function test_dispute_requires_an_independent_decision_and_an_explicit_winner_in_a_cup(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $opponent = User::factory()->create();
        $this->launch([$this->organizer, $opponent], ['format' => 'cup']);
        $match = '/api/matches/'.DB::table('matches')->value('id');
        $scores = ['score_a' => 2, 'score_b' => 0];
        $this->postJson("$match/report", $scores)->assertNoContent();
        $this->loginAs($opponent)->postJson("$match/dispute")->assertNoContent();
        $this->loginAs($this->organizer)->postJson("$match/resolve", $scores)->assertForbidden();
        $this->loginAs($admin)->postJson("$match/resolve", ['score_a' => 2, 'score_b' => 2])->assertUnprocessable();
        $this->assertDatabaseHas('matches', ['status' => 'disputed', 'confirmed_by' => null]);
        $this->postJson("$match/resolve", $scores)->assertNoContent();
        $this->assertDatabaseHas('matches', [
            'status' => 'finished', 'reported_by' => $this->organizer->id,
            'disputed_by' => $opponent->id, 'confirmed_by' => $admin->id,
        ]);
        $this->getJson('/api/catalog')->assertOk()->assertJsonPath('matches.0.reported_by', $this->organizer->id)
            ->assertJsonMissingPath('matches.0.disputed_by')->assertJsonMissingPath('matches.0.confirmed_by')
            ->assertJsonMissingPath('matches.0.created_at')->assertJsonMissingPath('matches.0.updated_at');
    }

    public function test_cup_advances_only_confirmed_winners_and_never_plays_a_bye(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create();
        $this->launch([$a, $b, $c], ['format' => 'cup']);
        $this->assertDatabaseCount('matches', 1);
        $this->getJson('/api/catalog')->assertJsonPath('competitions.0.bracket.0.bye', true)
            ->assertJsonPath('competitions.0.bracket.2.team_a_id', 1)
            ->assertJsonPath('competitions.0.bracket.2.team_b_id', null);

        $semi = '/api/matches/'.DB::table('matches')->value('id');
        $this->loginAs($b)->postJson("$semi/report", ['score_a' => 2, 'score_b' => 2])->assertUnprocessable();
        $this->postJson("$semi/report", ['score_a' => 0, 'score_b' => 2])->assertNoContent();
        $this->assertDatabaseCount('matches', 1);
        $this->loginAs($c)->postJson("$semi/approve")->assertNoContent();
        $this->postJson("$semi/approve")->assertConflict();
        $this->assertDatabaseCount('matches', 2);
        $this->assertDatabaseHas('matches', [
            'round' => 2, 'team_a_id' => 1, 'team_b_id' => 3, 'scheduled_at' => now()->addHour()->toDateTimeString(),
        ]);

        $final = '/api/matches/'.DB::table('matches')->where('round', 2)->value('id');
        $this->postJson("$final/report", ['score_a' => 4, 'score_b' => 3])->assertNoContent();
        $this->loginAs($this->organizer)->postJson("$final/approve")->assertNoContent();
        $this->assertDatabaseHas('competitions', ['status' => 'finished']);
        $this->assertDatabaseCount('matches', 2);
    }

    public function test_discussion_and_evidence_are_scoped_to_the_match_and_rechecked_on_download(): void
    {
        Storage::fake('local');
        $this->get('/api/matches/1/comments/1/attachment')->assertUnauthorized();
        [$a, $b, $c, $member, $outsider] = User::factory()->count(5)->create();
        $this->launch([$a, $b, $c]);
        $match = DB::table('matches')->first();
        DB::table('team_members')->insert(['team_id' => $match->team_a_id, 'user_id' => $member->id]);
        $url = "/api/matches/{$match->id}/comments";
        $this->loginAs($outsider)->getJson($url)->assertForbidden();
        $this->postJson($url, ['body' => 'Hi'])->assertForbidden();
        $this->loginAs($member)->postJson($url, ['body' => '   '])->assertUnprocessable();
        $this->postJson($url, ['body' => 'Screenshot', 'attachment' => UploadedFile::fake()
            ->createWithContent('fake.png', '<svg></svg>')])->assertJsonValidationErrors('attachment');

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $this->postJson($url, ['body' => 'Screenshot', 'attachment' => UploadedFile::fake()
            ->createWithContent('proof.png', $png)->size(2049)])->assertJsonValidationErrors('attachment');
        $this->postJson($url, ['body' => 'Screenshot', 'attachment' => UploadedFile::fake()
            ->createWithContent('proof.png', $png)])->assertNoContent();
        $file = $this->getJson($url)->assertJsonCount(1, 'comments')->assertJsonPath('comments.0.author', $member->name)
            ->assertJsonMissingPath('comments.0.attachment')->json('comments.0.attachment_url');
        $this->assertSame($png, $this->get($file)->assertOk()->assertHeader('Content-Type', 'image/png')->streamedContent());
        $this->loginAs($outsider)->getJson($file)->assertForbidden();
        $this->loginAs($this->organizer)->getJson('/api/matches/2/comments/1/attachment')->assertNotFound();
        $this->getJson($file)->assertOk();
        DB::table('team_members')->where('user_id', $member->id)->delete();
        $this->loginAs($member)->getJson($file)->assertForbidden();
    }
}
