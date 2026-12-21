<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PublicLimits;
use App\Services\Tournament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompetitionController extends Controller
{
    public const DATE_RULES = ['required', 'date', 'regex:/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d{1,6})?(Z|[+-]\d\d:\d\d)$/'];
    public const POINT_RULES = 'integer:strict|between:0,100';

    /** Create a league or cup using dates with UTC offsets. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:100',
            'game_id' => ['required', 'string', Rule::in(array_column(config('catalog.games'), 'id'))],
            /** @var 'league'|'cup' */
            'format' => 'required|in:league,cup',
            'description' => 'nullable|string|max:2000',
            'prize' => 'nullable|string|max:100',
            'registration_starts_at' => self::DATE_RULES,
            'registration_ends_at' => self::DATE_RULES,
            'starts_at' => self::DATE_RULES,
            'min_teams' => 'required|integer:strict|between:2,32',
            'max_teams' => 'required|integer:strict|between:2,32|gte:min_teams',
            'win_points' => self::POINT_RULES,
            'draw_points' => self::POINT_RULES,
            'loss_points' => self::POINT_RULES,
        ], __('competition.validation'));

        foreach (['registration_starts_at', 'registration_ends_at', 'starts_at'] as $field) {
            $data[$field] = $this->utc($data[$field]);
        }
        $deadline = $data['registration_ends_at'];
        if ($deadline <= now() || $deadline <= $data['registration_starts_at'] || $deadline > $data['starts_at']) {
            throw ValidationException::withMessages(['registration_ends_at' => __('competition.dates')]);
        }

        $data += ['win_points' => 3, 'draw_points' => 1, 'loss_points' => 0];
        if ($data['win_points'] < $data['draw_points'] || $data['draw_points'] < $data['loss_points']) {
            throw ValidationException::withMessages(['draw_points' => __('competition.points')]);
        }

        $id = DB::transaction(function () use ($request, $data): int {
            PublicLimits::check('competitions', $request->user()->id);

            return DB::table('competitions')->insertGetId($data + [
                'organizer_id' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return response()->json(['id' => $id], 201);
    }

    /** Register a team as its captain. */
    public function register(Request $request, int $id): Response
    {
        $data = $request->validate(['team_id' => 'required|integer:strict|min:1'], __('competition.validation'));
        DB::transaction(function () use ($request, $data, $id) {
            $competition = $this->registration($id);
            $team = $this->captainTeam($request->user(), $data['team_id'], $competition);
            abort_if($team->game_id !== $competition->game_id, 422, __('competition.game'));

            $ids = DB::table('registrations')->where('competition_id', $id)->pluck('team_id')->all();
            abort_if(in_array($team->id, $ids, true), 409, __('competition.duplicate'));
            abort_if(count($ids) >= $competition->max_teams, 409, __('competition.full'));
            $this->checkRosters($ids, $team->id);

            DB::table('registrations')->insert(['competition_id' => $id, 'team_id' => $team->id, 'created_at' => now()]);
        }, 3);

        return response()->noContent();
    }

    /** Withdraw during registration or remove an entrant as a manager before launch. */
    public function withdraw(Request $request, int $id, int $teamId): Response
    {
        DB::transaction(function () use ($request, $id, $teamId) {
            $competition = $this->registration($id);
            if (! $this->manages($request->user(), $competition)) {
                $this->captainTeam($request->user(), $teamId, $competition);
            }
            $removed = DB::table('registrations')->where('competition_id', $id)->where('team_id', $teamId)->delete();
            abort_unless($removed, 404, __('competition.missing'));
        }, 3);

        return response()->noContent();
    }

    /** Extend registration before launch and move the start if needed. */
    public function extend(Request $request, int $id): Response
    {
        $data = $request->validate(['registration_ends_at' => self::DATE_RULES], __('competition.validation'));
        $deadline = $this->utc($data['registration_ends_at']);

        DB::transaction(function () use ($request, $id, $deadline) {
            $competition = $this->registration($id, manager: $request->user());
            if ($deadline <= now() || $deadline->lte($competition->registration_ends_at)) {
                throw ValidationException::withMessages(['registration_ends_at' => __('competition.extension')]);
            }

            DB::table('competitions')->where('id', $id)->update([
                'registration_ends_at' => $deadline,
                'starts_at' => $deadline->max($competition->starts_at),
                'updated_at' => now(),
            ]);
        }, 3);

        return response()->noContent();
    }

    /** Generate the schedule after registration closes. */
    public function start(Request $request, int $id): Response
    {
        DB::transaction(function () use ($request, $id) {
            $competition = $this->registration($id, manager: $request->user());
            abort_if(now()->lt($competition->registration_ends_at), 409, __('competition.early'));

            $ids = DB::table('registrations')->where('competition_id', $id)->pluck('team_id')->all();
            abort_if(count($ids) < $competition->min_teams, 409, __('competition.minimum'));
            $this->checkRosters($ids);
            PublicLimits::checkSchedule($competition->format, count($ids));

            DB::table('competitions')->where('id', $id)->update(['status' => 'live', 'updated_at' => now()]);
            Tournament::schedule($competition);
        }, 3);

        return response()->noContent();
    }

    private function utc(string $date): Carbon
    {
        return Carbon::parse($date)->utc()->startOfSecond();
    }

    private function registration(int $id, ?User $manager = null): object
    {
        $competition = DB::table('competitions')->lockForUpdate()->find($id);
        abort_unless($competition, 404, __('competition.missing'));
        abort_if($manager && ! $this->manages($manager, $competition), 403, __('competition.manager'));
        abort_if($competition->status !== 'registration', 409, __('competition.closed'));

        return $competition;
    }

    private function manages(User $user, object $competition): bool
    {
        return $user->is_admin || $user->id === $competition->organizer_id;
    }

    private function captainTeam(User $user, int $teamId, object $competition): object
    {
        $team = DB::table('teams')->lockForUpdate()->find($teamId);
        abort_unless($team, 404, __('competition.missing'));
        abort_unless($user->id === $team->captain_id && ! $team->is_blocked, 403, __('competition.captain'));

        $now = now();
        abort_if($now->lt($competition->registration_starts_at) || $now->gte($competition->registration_ends_at),
            409, __('competition.closed'));

        return $team;
    }

    private function checkRosters(array $ids, ?int $joining = null): void
    {
        $checked = $joining ? [$joining] : $ids;
        $members = DB::table('team_members')->whereIn('team_id', $checked);
        $overlap = $joining
            ? (clone $members)->whereIn('user_id', DB::table('team_members')->whereIn('team_id', $ids)->select('user_id'))
            : (clone $members)->groupBy('user_id')->havingRaw('COUNT(*) > 1');
        abort_if($overlap->exists(), 409, __('competition.overlap'));

        $blocked = (! $joining && DB::table('teams')->whereIn('id', $ids)->where('is_blocked', true)->exists())
            || $members->join('users', 'users.id', '=', 'team_members.user_id')->where('users.is_blocked', true)->exists();
        abort_if($blocked, 409, __('competition.blocked'));
    }
}
