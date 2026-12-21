<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as DiscordUser;
use Tests\TestCase;

class PublicModeTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
    private const TEAM = ['name' => 'Falcons', 'tag' => 'FL', 'game_id' => 'cs2'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->detectEnvironment(fn () => 'production');
        $this->withHeader('Sec-Fetch-Site', 'same-origin');
        Storage::fake('local');
    }

    private function account(int $number): array
    {
        return [
            'name' => 'Test', 'email' => "test$number@example.com", 'is_admin' => true,
            'password' => 'password', 'password_confirmation' => 'password',
        ];
    }

    public function test_signups_are_limited_per_ip_and_across_the_instance(): void
    {
        (new DatabaseSeeder)->run();
        foreach (range(1, 5) as $number) {
            $this->postJson('/api/register', $this->account($number))->assertCreated()->assertJsonPath('user.is_admin', false);
        }
        $this->postJson('/api/register', $this->account(6))->assertTooManyRequests()->assertHeader('Retry-After');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2']);
        DB::table('users')->insert(array_fill(0, 494, ['name' => 'Player']));
        $this->postJson('/api/register', $this->account(7))->assertCreated();
        $this->postJson('/api/register', $this->account(8))->assertConflict();
        $this->assertSame(500, User::where('id', '>', 0)->count());
    }

    public function test_login_throttling_combines_normalized_email_and_ip_limits(): void
    {
        foreach (range(1, 5) as $n) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.$n"])
                ->postJson('/api/login', ['email' => ' player@example.com '])->assertUnprocessable();
        }
        $this->postJson('/api/login', ['email' => 'PLAYER@example.com'])->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (range(1, 10) as $n) {
            $this->postJson('/api/login', ['email' => "user$n@example.com"])->assertUnprocessable();
        }
        $this->postJson('/api/login', ['email' => 'another@example.com'])->assertTooManyRequests();
    }

    public function test_passwords_cannot_be_truncated_or_contain_a_null_byte(): void
    {
        $password = str_repeat('p', 72);
        $user = User::factory()->create(['password' => $password]);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => $password.'x'])->assertUnprocessable();
        $this->postJson('/api/register', [
            'password' => "invalid\0password", 'password_confirmation' => "invalid\0password",
        ] + $this->account(2))->assertJsonValidationErrors('password');
        $this->assertGuest('web');
    }

    public function test_a_missing_discord_id_cannot_log_in_a_local_account(): void
    {
        User::factory()->create(['is_admin' => true]);
        config(['services.discord.client_id' => 'test', 'services.discord.client_secret' => 'test']);
        Socialite::shouldReceive('driver->user')->once()->andReturn((new DiscordUser)->map(['id' => null]));
        $this->get('/auth/discord/callback?code=test')->assertRedirect('http://localhost:8787/?auth_error=discord_failed');
        $this->assertGuest('web');
    }

    public function test_write_throttle_does_not_limit_reads(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (range(1, 30) as $n) {
            $this->deleteJson('/api/follows/teams/1')->assertNoContent();
        }
        $this->deleteJson('/api/follows/teams/1')->assertTooManyRequests();
        $this->getJson('/api/community')->assertOk();
    }

    public function test_team_and_competition_limits_are_enforced_on_creation(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (range(1, 5) as $n) {
            $this->postJson('/api/teams', ['name' => "Team $n"] + self::TEAM)->assertCreated();
        }
        $this->postJson('/api/teams', self::TEAM)->assertConflict();
        $event = [
            'name' => 'League', 'format' => 'league', 'game_id' => 'cs2', 'min_teams' => 2, 'max_teams' => 8,
            'registration_starts_at' => now()->toISOString(), 'registration_ends_at' => now()->addHour()->toISOString(),
            'starts_at' => now()->addDay()->toISOString(),
        ];
        foreach (range(1, 10) as $n) {
            $this->postJson('/api/competitions', $event)->assertCreated();
        }
        $this->postJson('/api/competitions', $event)->assertConflict();
    }

    public function test_twentieth_member_can_join_and_next_invitation_is_preserved(): void
    {
        $captain = User::factory()->create();
        $team = $this->actingAs($captain)->postJson('/api/teams', self::TEAM)->assertCreated()->json('team.id');
        foreach (User::factory()->count(18)->create() as $player) {
            DB::table('team_members')->insert(['team_id' => $team, 'user_id' => $player->id]);
        }
        foreach (User::factory()->count(2)->create() as $index => $player) {
            $invite = DB::table('invitations')->insertGetId(['team_id' => $team, 'user_id' => $player->id, 'created_at' => now()]);
            $this->app['auth']->forgetGuards();
            $this->actingAs($player, 'web')->postJson("/api/invitations/$invite/accept")->assertStatus($index === 0 ? 204 : 409);
        }
        $this->assertDatabaseCount('team_members', 20);
        $this->assertDatabaseHas('invitations', ['id' => $invite, 'user_id' => $player->id]);
    }

    public function test_logo_is_reencoded_or_rejected_if_gd_is_unavailable(): void
    {
        $this->actingAs(User::factory()->create());
        $large = UploadedFile::fake()->createWithContent('large.png', base64_decode(self::PNG))->size(2049);
        $this->postJson('/api/teams', ['logo' => $large] + self::TEAM)->assertJsonValidationErrors('logo');
        $logo = UploadedFile::fake()->createWithContent('logo.png', base64_decode(self::PNG).'private bytes');
        $response = $this->postJson('/api/teams', ['logo' => $logo] + self::TEAM);
        $disk = Storage::disk('local');
        if (! extension_loaded('gd')) {
            $response->assertStatus(503);
            $this->assertSame([], $disk->allFiles());
            $this->assertDatabaseCount('teams', 0);

            return;
        }
        $response->assertCreated();
        $png = $disk->get(DB::table('teams')->value('logo'));
        $this->assertStringNotContainsString('private bytes', $png);
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($png)[2]);
    }

    public function test_invalid_or_large_processed_images_are_never_stored(): void
    {
        $this->actingAs(User::factory()->create());
        $truncated = UploadedFile::fake()->createWithContent('image.png', substr(base64_decode(self::PNG), 0, 33));
        $this->postJson('/api/teams', ['logo' => $truncated] + self::TEAM)
            ->assertStatus(extension_loaded('gd') ? 422 : 503);
        if (extension_loaded('gd')) {
            $image = imagecreatetruecolor(512, 512);
            for ($i = 0; $i < 512 * 512; $i++) {
                imagesetpixel($image, $i % 512, intdiv($i, 512), mt_rand(0, 0xffffff));
            }
            ob_start();
            imagepng($image);
            $file = UploadedFile::fake()->createWithContent('noise.png', ob_get_clean());
            $this->withHeader('Accept-Language', 'pl')->postJson('/api/teams', ['logo' => $file] + self::TEAM)
                ->assertUnprocessable()->assertJsonPath('errors.logo.0', __('limits.encoded_size'));
        }
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('teams', 0);
    }

    public function test_comment_and_image_limits_do_not_leave_orphan_files(): void
    {
        (new DatabaseSeeder)->run();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $match = DB::table('matches')->insertGetId([
            'competition_id' => -2, 'team_a_id' => -9, 'team_b_id' => -10,
            'round' => 10, 'slot' => 1, 'scheduled_at' => now(),
        ]);
        $path = "/api/matches/$match/comments";
        $png = base64_decode(self::PNG);
        $oversized = UploadedFile::fake()->createWithContent('large.png', substr_replace($png, pack('N', 3000), 16, 4));
        $this->postJson($path, ['body' => 'Score', 'attachment' => $oversized])->assertJsonValidationErrors('attachment');
        $row = ['match_id' => $match, 'user_id' => $admin->id, 'body' => 'Score', 'created_at' => now()];
        if (extension_loaded('gd')) {
            ob_start();
            imagejpeg(imagecreatetruecolor(5, 5));
            $jpeg = ob_get_clean();
            $metadata = 'sensitive comment';
            $jpeg = substr_replace($jpeg, "\xff\xfe".pack('n', strlen($metadata) + 2).$metadata, 2, 0);
            $file = UploadedFile::fake()->createWithContent('score.jpg', $jpeg);
            $this->postJson($path, ['body' => 'Score', 'attachment' => $file])->assertNoContent();
            $stored = Storage::disk('local')->get(DB::table('match_comments')->value('attachment'));
            $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($stored)[2]);
            $this->assertStringNotContainsString($metadata, $stored);
            DB::table('match_comments')->insert(array_fill(0, 14, $row + ['attachment' => 'existing.png']));
            $file = UploadedFile::fake()->createWithContent('score.png', $png);
            $this->postJson($path, ['body' => 'Score', 'attachment' => $file])->assertConflict();
            $this->assertCount(1, Storage::disk('local')->allFiles());
        }
        $this->postJson($path, ['body' => 'Text only'])->assertNoContent();
        DB::table('match_comments')->insert(array_fill(0, 100 - DB::table('match_comments')->count(), $row));
        $this->postJson($path, ['body' => 'Another comment'])->assertConflict();
    }
}
