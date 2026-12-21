<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class CommunityController extends Controller
{
    /**
     * List invitations and follows.
     *
     * @response array{
     *   user_id: int,
     *   invitations: array<array{id: int, team_id: int, team_name: string}>,
     *   following: array{teams: array<int>, competitions: array<int>}
     * }
     */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $invitations = DB::table('invitations')
            ->join('teams', 'teams.id', '=', 'invitations.team_id')
            ->where('invitations.user_id', $userId)
            ->where('teams.is_blocked', false)
            ->latest('invitations.id')
            ->get(['invitations.id', 'team_id', 'teams.name as team_name']);
        $follows = DB::table('follows')->where('user_id', $userId)->get();

        return response()->json([
            'user_id' => $userId,
            'invitations' => $invitations,
            'following' => [
                'teams' => $follows->where('type', 'teams')->pluck('target_id'),
                'competitions' => $follows->where('type', 'competitions')->pluck('target_id'),
            ],
        ]);
    }

    /** Follow a team or competition, including a demo entry. */
    public function follow(Request $request, string $type, int $id): Response
    {
        $target = DB::table($type)->where('id', $id);
        if ($type === 'teams') {
            $target->where('is_blocked', false);
        }
        abort_unless($target->exists(), 404, __('community.follow_missing'));

        DB::table('follows')->insertOrIgnore([
            'user_id' => $request->user()->id, 'type' => $type, 'target_id' => $id,
        ]);

        return response()->noContent();
    }

    /** Stop following a catalog entry. */
    public function unfollow(Request $request, string $type, int $id): Response
    {
        DB::table('follows')->where([
            'user_id' => $request->user()->id, 'type' => $type, 'target_id' => $id,
        ])->delete();

        return response()->noContent();
    }
}
