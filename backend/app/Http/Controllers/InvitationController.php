<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PublicLimits;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvitationController extends Controller
{
    /** Invite an existing player by email or account ID. */
    public function store(Request $request, int $id): Response
    {
        $team = DB::table('teams')->find($id);
        abort_unless($team, 404);
        abort_unless($team->captain_id === $request->user()->id, 403, __('community.captain_only'));
        abort_if($team->is_blocked, 403, __('community.team_blocked'));

        $data = $request->validate([
            'email' => ['bail', 'nullable', 'required_without:user_id', 'prohibits:user_id', 'email', 'max:254'],
            'user_id' => ['bail', 'nullable', 'required_without:email', 'integer', 'min:1'],
        ], ['email' => __('community.invite_to'), 'user_id' => __('community.invite_to')]);

        $field = isset($data['email']) ? 'email' : 'user_id';
        $player = User::where('is_blocked', false);
        $userId = isset($data['email'])
            ? $player->where('email', mb_strtolower($data['email']))->value('id')
            : $player->whereKey($data['user_id'])->value('id');
        if (! $userId) {
            throw ValidationException::withMessages([$field => __('community.user_missing')]);
        }

        $member = ['team_id' => $id, 'user_id' => $userId];
        if (DB::table('team_members')->where($member)->exists()) {
            throw ValidationException::withMessages([$field => __('community.already_member')]);
        }
        if (! DB::table('invitations')->insertOrIgnore($member + ['created_at' => now()])) {
            throw ValidationException::withMessages([$field => __('community.already_invited')]);
        }

        return response()->noContent();
    }

    /** Join the inviting team if this would not put the player on opposing rosters. */
    public function accept(Request $request, int $id): Response
    {
        $userId = $request->user()->id;
        DB::transaction(function () use ($id, $userId) {
            $invitation = DB::table('invitations')->where('user_id', $userId)->lockForUpdate()->find($id);
            abort_unless($invitation, 404);

            $team = DB::table('teams')->find($invitation->team_id);
            abort_if($team->is_blocked, 403, __('community.team_blocked'));
            PublicLimits::checkTeamSize($team->id);
            if ($this->hasCompetitionConflict($team->id, $userId)) {
                throw ValidationException::withMessages(['team_id' => __('community.roster_conflict')]);
            }

            DB::table('team_members')->insert(['team_id' => $team->id, 'user_id' => $userId]);
            DB::table('invitations')->delete($id);
        });

        return response()->noContent();
    }

    /** Dismiss an invitation received by this account. */
    public function decline(Request $request, int $id): Response
    {
        $deleted = DB::table('invitations')->where('user_id', $request->user()->id)->delete($id);
        abort_unless($deleted, 404);

        return response()->noContent();
    }

    private function hasCompetitionConflict(int $teamId, int $userId): bool
    {
        $competitions = DB::table('registrations')
            ->join('competitions', 'competitions.id', '=', 'registrations.competition_id')
            ->where('team_id', $teamId)
            ->whereIn('competitions.status', ['registration', 'live'])
            ->select('competition_id');

        return DB::table('team_members')
            ->join('registrations', 'registrations.team_id', '=', 'team_members.team_id')
            ->where('user_id', $userId)
            ->whereIn('competition_id', $competitions)
            ->exists();
    }
}
