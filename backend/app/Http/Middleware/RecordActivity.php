<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RecordActivity
{
    public static function catalogRevision(): int
    {
        return (int) DB::table('activity_logs')->where('updates_catalog', true)->max('id');
    }

    public function handle(Request $request, Closure $next)
    {
        $actor = $request->user()?->id;
        $response = $next($request);
        $discord = $request->is('auth/discord/callback');
        if ($discord || $response->isServerError() || (! $request->isMethodSafe() && $response->isSuccessful())) {
            $action = $request->method().' /'.$request->path();
            if ($discord) {
                $action = str_contains($response->headers->get('Location', ''), 'auth=discord')
                    ? 'Discord login' : 'Discord login failed';
            }
            $id = DB::table('activity_logs')->insertGetId([
                'user_id' => $request->user()?->id ?? $actor,
                'action' => ($response->isServerError() ? $response->getStatusCode().' ' : '').$action,
                'updates_catalog' => $response->isSuccessful() && ! $request->is(
                    'api/login', 'api/logout', 'api/register', 'api/follows/*', 'api/teams/*/invitations', 'api/invitations/*/decline'
                ),
                'created_at' => now(),
            ]);
            if (app()->isProduction() && $id > 10000 && $id % 100 === 0) {
                DB::table('activity_logs')->where('id', '<=', $id - 10000)->delete();
            }
        }

        return $response;
    }
}
