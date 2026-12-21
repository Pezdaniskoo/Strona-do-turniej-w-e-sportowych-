<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class PublicLimits
{
    private const MAX_MEMBERS = 20;
    private const MAX_MATCHES = 3000;

    public static function checkTeamSize(int $teamId): void
    {
        if (app()->isProduction() && DB::table('team_members')->where('team_id', $teamId)->count() >= self::MAX_MEMBERS) {
            abort(409, __('limits.members', ['max' => self::MAX_MEMBERS]));
        }
    }

    public static function checkSchedule(string $format, int $teams): void
    {
        if (! app()->isProduction()) {
            return;
        }

        // Reserve all N−1 matches per active cup, including rounds without pairings yet.
        $cups = DB::table('competitions')->where('format', 'cup')->where('status', 'live')->pluck('id');
        $reserved = DB::table('registrations')->whereIn('competition_id', $cups)->count() - $cups->count();
        $other = DB::table('matches')->whereNotIn('competition_id', $cups)->count();
        $needed = $format === 'cup' ? $teams - 1 : intdiv($teams * ($teams - 1), 2);
        abort_if($other + $reserved + $needed > self::MAX_MATCHES, 409, __('limits.matches', ['max' => self::MAX_MATCHES]));
    }

    public static function register(array $fields, string $ip): User
    {
        if (! app()->isProduction()) {
            return User::create($fields);
        }

        return DB::transaction(function () use ($fields, $ip) {
            $key = 'signups:'.$ip;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                abort(429, __('limits.signups'), ['Retry-After' => RateLimiter::availableIn($key)]);
            }
            abort_if(User::where('id', '>', 0)->count() >= 500, 409, __('limits.accounts'));

            $user = User::create($fields);
            RateLimiter::hit($key, 3600);

            return $user;
        });
    }

    // Count and insert in the same SQLite IMMEDIATE transaction.
    public static function check(string $resource, int $userId): void
    {
        if (! app()->isProduction()) {
            return;
        }

        [$table, $owner, $personal, $total] = match ($resource) {
            'teams' => ['teams', 'captain_id', 5, 500],
            'competitions' => ['competitions', 'organizer_id', 10, 250],
            'comments' => ['match_comments', 'user_id', 100, 5000],
            'attachments' => ['match_comments', 'user_id', 15, 500],
        };
        $rows = DB::table($table)->where('id', '>', 0);
        if ($resource === 'attachments') {
            $rows->whereNotNull('attachment');
        }
        abort_if($rows->count() >= $total, 409, __('limits.capacity'));
        abort_if($rows->where($owner, $userId)->count() >= $personal, 409, __('limits.'.$resource, ['max' => $personal]));
    }
}
