<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DiscordEgress;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as DiscordUser;
use Mockery;
use Tests\TestCase;
use UnexpectedValueException;

class DiscordAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.discord.client_id' => 'test-id',
            'services.discord.client_secret' => 'test-secret',
        ]);
    }

    private function profile(?string $email = 'discord@example.com'): void
    {
        $profile = (new DiscordUser)->map([
            'id' => 'discord-123',
            'name' => 'Discord Player',
            'nickname' => 'player',
            'email' => $email,
            'avatar' => null,
        ]);
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($profile);
        Socialite::shouldReceive('driver')->with('discord')->once()->andReturn($provider);
    }

    public function test_discord_creates_an_account_and_reuses_it_on_next_login(): void
    {
        $this->profile();
        $this->get('/auth/discord/callback?code=test')->assertRedirect('http://localhost:8787/?auth=discord');
        $user = User::firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('discord-123', $user->discord_id);
        $this->assertNull($user->password);

        $this->postJson('/api/logout');
        $this->profile();
        $this->get('/auth/discord/callback?code=next')->assertRedirect('http://localhost:8787/?auth=discord');
        $this->assertDatabaseCount('users', 1);
        $this->assertAuthenticatedAs($user);
    }

    public function test_discord_does_not_take_over_a_local_account_with_the_same_email(): void
    {
        $existing = User::factory()->create(['email' => 'discord@example.com']);
        $this->profile();

        $this->get('/auth/discord/callback?code=test')->assertRedirect('http://localhost:8787/?auth_error=email_in_use');
        $this->assertGuest();
        $this->assertNull($existing->fresh()->discord_id);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_discord_can_register_without_an_email(): void
    {
        $this->profile(null);

        $this->get('/auth/discord/callback?code=test')->assertRedirect('http://localhost:8787/?auth=discord');
        $this->assertAuthenticated();
        $this->assertNull(User::firstOrFail()->email);
    }

    public function test_blocked_account_cannot_log_in_through_discord(): void
    {
        User::factory()->create(['discord_id' => 'discord-123', 'is_blocked' => true]);
        $this->profile();

        $this->get('/auth/discord/callback?code=test')->assertRedirect('http://localhost:8787/?auth_error=account_blocked');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_invalid_oauth_state_does_not_create_a_session(): void
    {
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('discord')->once()->andReturn($provider);

        $this->get('/auth/discord/callback?code=test')->assertRedirect('http://localhost:8787/?auth_error=discord_failed');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_public_discord_consent_and_stateful_requests_use_only_the_relay(): void
    {
        config(['services.discord.use_egress' => true]);
        $url = $this->get('/auth/discord/redirect')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://discord.com/api/oauth2/authorize?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $params);
        $this->assertArrayNotHasKey('prompt', $params);
        $this->assertSame('identify email', $params['scope']);
        $this->assertSame(session('state'), $params['state']);

        $callback = Request::create('/auth/discord/callback', 'GET', ['code' => 'sample', 'state' => $params['state']]);
        $callback->setLaravelSession($this->app['session.store']);
        $client = DiscordEgress::client();
        $stack = $client->getConfig('handler');
        $stack->setHandler(new MockHandler([
            new Response(200, [], '{"access_token":"sample-token"}'),
            new Response(200, [], '{"id":"123","username":"Player","discriminator":"0"}'),
        ]));
        $history = [];
        $stack->push(Middleware::history($history));
        $profile = Socialite::driver('discord')->setRequest($callback)->setHttpClient($client)->user();

        $this->assertSame('123', $profile->getId());
        $this->assertNull(session('state'));
        $this->assertCount(2, $history);
        $this->assertSame('http://discord-egress:8080/api/oauth2/token', (string) $history[0]['request']->getUri());
        $this->assertSame('http://discord-egress:8080/api/users/@me', (string) $history[1]['request']->getUri());
        $this->assertSame('Bearer sample-token', $history[1]['request']->getHeaderLine('Authorization'));
        $this->assertFalse($history[0]['options']['allow_redirects']);
    }

    public function test_relay_rejects_unexpected_discord_requests_before_transport(): void
    {
        $client = DiscordEgress::client();
        $client->getConfig('handler')->setHandler(new MockHandler());
        $this->expectException(UnexpectedValueException::class);
        $client->get('https://discord.com/api/users/@me?extra=value');
    }

    public function test_public_callback_rejects_mismatched_state_without_logging_query_values(): void
    {
        config(['services.discord.use_egress' => true]);
        $this->withSession(['state' => 'expected'])
            ->get('/auth/discord/callback?state=wrong&code=sample')
            ->assertRedirect('http://localhost:8787/?auth_error=discord_failed')
            ->assertSessionMissing('state');
        $this->assertDatabaseHas('activity_logs', ['action' => 'Discord login failed']);
        $this->assertGuest();
    }

    public function test_discord_signup_preserves_the_public_rate_limit_response(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        foreach (range(1, 5) as $i) {
            RateLimiter::hit('signups:127.0.0.1', 3600);
        }
        $this->profile();
        $this->get('/auth/discord/callback?code=sample')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_cancelled_and_unconfigured_discord_return_clear_statuses(): void
    {
        $this->get('/auth/discord/callback?error=access_denied')
            ->assertRedirect('http://localhost:8787/?auth_error=discord_cancelled');
        config(['services.discord.client_secret' => null]);
        $this->getJson('/api/auth/config')->assertJsonPath('discord_enabled', false);
        $this->get('/auth/discord/redirect')
            ->assertRedirect('http://localhost:8787/?auth_error=discord_disabled');
        $this->assertGuest();
    }
}
