<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    /**
     * List accounts, teams, registrations and the last 100 actions.
     *
     * @response array{
     *   users: array<array{id: int, name: string, email: string|null, is_admin: bool, is_blocked: bool}>,
     *   teams: array<array{id: int, name: string, tag: string, is_blocked: bool}>,
     *   registrations: array<array{id: int, competition_id: int, team_id: int, team_name: string, competition_name: string, status: string}>,
     *   logs: array<array{id: int, action: string, user_id: int|null, created_at: string}>
     * }
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403, __('community.admin_only'));

        $users = User::where('id', '>', 0)->orderBy('name')->get(['id', 'name', 'email', 'is_admin', 'is_blocked'])
            ->makeVisible(['is_admin', 'is_blocked']);
        $teams = DB::table('teams')->where('id', '>', 0)->orderBy('name')->get(['id', 'name', 'tag', 'is_blocked']);
        foreach ($teams as $team) {
            $team->is_blocked = (bool) $team->is_blocked;
        }
        $registrations = DB::table('registrations')
            ->join('teams', 'teams.id', '=', 'registrations.team_id')
            ->join('competitions', 'competitions.id', '=', 'registrations.competition_id')
            ->where('competition_id', '>', 0)->latest('registrations.id')
            ->get([
                'registrations.id', 'competition_id', 'team_id', 'teams.name as team_name',
                'competitions.name as competition_name', 'competitions.status',
            ]);
        $logs = DB::table('activity_logs')->latest('id')->limit(100)
            ->get(['id', 'action', 'user_id', 'created_at']);

        return response()->json(compact('users', 'teams', 'registrations', 'logs'));
    }

    /** Block or restore another account. */
    public function user(Request $request, int $id): Response
    {
        abort_unless($request->user()->is_admin, 403, __('community.admin_only'));
        abort_if($request->user()->id === $id, 403, __('community.self_block'));
        $data = $request->validate(['is_blocked' => ['required', 'boolean']]);
        $user = User::findOrFail($id);
        $user->is_blocked = $data['is_blocked'];
        $user->save();

        return response()->noContent();
    }

    /** Block or restore a team. */
    public function team(Request $request, int $id): Response
    {
        abort_unless($request->user()->is_admin, 403, __('community.admin_only'));
        $data = $request->validate(['is_blocked' => ['required', 'boolean']]);
        abort_unless(DB::table('teams')->where('id', $id)->exists(), 404);
        DB::table('teams')->where('id', $id)->update($data + ['updated_at' => now()]);

        return response()->noContent();
    }
}
