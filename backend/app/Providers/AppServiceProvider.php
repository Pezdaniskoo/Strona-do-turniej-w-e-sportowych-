<?php

namespace App\Providers;

use App\ApiDocumentation;
use Dedoc\Scramble\Scramble;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Discord\Provider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('discord', Provider::class);
        });

        RateLimiter::for('authentication', function (Request $request) {
            $limits = [Limit::perMinute(10)->by('ip:'.$request->ip())];
            $email = $request->input('email');
            if (app()->isProduction() && is_string($email) && $request->isMethod('POST')) {
                $account = hash('sha256', mb_strtolower(trim($email)));
                $limits[] = Limit::perMinute(5)->by($request->route()->getActionMethod().':'.$account);
            }

            return $limits;
        });

        RateLimiter::for('writes', function (Request $request) {
            if (! app()->isProduction() || $request->isMethodSafe()) {
                return Limit::none();
            }

            return [
                Limit::perMinute(30)->by('user:'.$request->user()->id),
                Limit::perMinute(90)->by('ip:'.$request->ip()),
            ];
        });

        Scramble::configure()
            ->withDocumentTransformers(ApiDocumentation::document(...))
            ->withOperationTransformers(ApiDocumentation::operation(...));
    }
}
