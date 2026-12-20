<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DiscordEgress;
use App\Services\PublicLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class DiscordController extends Controller
{
    public function configuration(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['discord_enabled' => $this->enabled()]);
    }

    public function redirect()
    {
        if (! $this->enabled()) {
            return $this->failure('discord_disabled');
        }

        $provider = Socialite::driver('discord')->scopes(['identify', 'email']);
        if (config('services.discord.use_egress')) {
            $provider->withConsent();
        }

        return $provider->redirect();
    }

    public function callback(Request $request)
    {
        if (! $this->enabled()) {
            return $this->failure('discord_disabled');
        }
        if ($request->has('error')) {
            return $this->failure('discord_cancelled');
        }

        try {
            $provider = Socialite::driver('discord');
            if (config('services.discord.use_egress')) {
                $provider->setHttpClient(DiscordEgress::client());
            }
            $profile = $provider->user();
            $discordId = $profile->getId();
            if ((! is_string($discordId) && ! is_int($discordId)) || blank($discordId)) {
                return $this->failure('discord_failed');
            }
            $user = User::where('discord_id', $discordId)->first();

            if ($user?->is_blocked) {
                return $this->failure('account_blocked');
            }

            if (! $user) {
                $email = $profile->getEmail() ? mb_strtolower($profile->getEmail()) : null;
                // Never link accounts by email alone.
                if ($email && User::where('email', $email)->exists()) {
                    return $this->failure('email_in_use');
                }
                $user = PublicLimits::register([
                    'name' => mb_substr($profile->getName() ?: $profile->getNickname() ?: 'Player', 0, 40),
                    'email' => $email,
                    'discord_id' => $discordId,
                    'avatar_url' => $profile->getAvatar(),
                ], $request->ip());
            }

            Auth::guard('web')->login($user);
            $request->session()->regenerate();

            return redirect(rtrim(config('services.frontend_url'), '/').'/?auth=discord');
        } catch (HttpException $exception) {
            throw $exception;
        } catch (Throwable) {
            return $this->failure('discord_failed');
        }
    }

    private function enabled(): bool
    {
        return filled(config('services.discord.client_id'))
            && filled(config('services.discord.client_secret'));
    }

    private function failure(string $code)
    {
        return redirect(rtrim(config('services.frontend_url'), '/').'/?auth_error='.$code);
    }
}
