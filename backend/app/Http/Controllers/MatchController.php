<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ImageUpload;
use App\Services\PublicLimits;
use App\Services\Tournament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MatchController extends Controller
{
    public const SCORE_RULES = [
        'score_a' => 'required|integer:strict|between:0,999',
        'score_b' => 'required|integer:strict|between:0,999',
    ];

    /** Report scores in the displayed order. */
    public function report(Request $request, int $id): Response
    {
        $scores = $request->validate(self::SCORE_RULES, __('competition.validation'));

        return $this->result($request->user(), $id, 'report', $scores);
    }

    /** Approve a score as the opposing captain or a manager outside the reporting team. */
    public function approve(Request $request, int $id): Response
    {
        return $this->result($request->user(), $id, 'approve');
    }

    /** Challenge a pending score as the opposing captain. */
    public function dispute(Request $request, int $id): Response
    {
        return $this->result($request->user(), $id, 'dispute');
    }

    /** Resolve a dispute as an organizer or administrator outside the reporting team. */
    public function resolve(Request $request, int $id): Response
    {
        $scores = $request->validate(self::SCORE_RULES, __('competition.validation'));

        return $this->result($request->user(), $id, 'resolve', $scores);
    }

    private function result(User $user, int $id, string $action, array $scores = []): Response
    {
        DB::transaction(function () use ($user, $id, $action, $scores) {
            // Lock the competition before pairing winners of concurrent matches.
            $competition = DB::table('competitions')->where('id', DB::table('matches')
                ->select('competition_id')->where('id', $id))->lockForUpdate()->first();
            abort_unless($competition, 404, __('competition.missing'));
            $match = DB::table('matches')->lockForUpdate()->find($id);
            $expected = match ($action) {
                'report' => 'scheduled',
                'resolve' => 'disputed',
                default => 'pending',
            };
            abort_if($competition->status !== 'live' || $match->status !== $expected, 409, __('competition.state'));

            $teamId = DB::table('teams')->whereIn('id', [$match->team_a_id, $match->team_b_id])
                ->where('is_blocked', false)->where('captain_id', $user->id)->value('id');
            $manager = $user->is_admin || $user->id === $competition->organizer_id;
            if ($action === 'report') {
                abort_unless($teamId, 403, __('competition.captain'));
            } else {
                $reporter = $user->id === $match->reported_by || DB::table('team_members')
                    ->where('user_id', $user->id)->where('team_id', $match->reported_team_id)->exists();
                $allowed = match ($action) {
                    'dispute' => (bool) $teamId,
                    'resolve' => $manager,
                    'approve' => $teamId || $manager,
                };
                abort_if($reporter, 403, __('competition.reporter'));
                abort_unless($allowed, 403, __('competition.decision'));
            }

            if ($scores && $competition->format === 'cup' && $scores['score_a'] === $scores['score_b']) {
                throw ValidationException::withMessages(['score_b' => __('competition.draw')]);
            }
            $changes = match ($action) {
                'report' => ['status' => 'pending', 'reported_by' => $user->id, 'reported_team_id' => $teamId],
                'dispute' => ['status' => 'disputed', 'disputed_by' => $user->id],
                'approve', 'resolve' => ['status' => 'finished', 'confirmed_by' => $user->id],
            };
            DB::table('matches')->where('id', $id)->update($changes + $scores + ['updated_at' => now()]);

            if ($changes['status'] === 'finished') {
                if ($competition->format === 'cup') {
                    Tournament::schedule($competition);
                }
                $open = DB::table('matches')->where('competition_id', $competition->id)->where('status', '!=', 'finished');
                if (! $open->exists()) {
                    DB::table('competitions')->where('id', $competition->id)
                        ->update(['status' => 'finished', 'updated_at' => now()]);
                }
            }
        }, 3);

        return response()->noContent();
    }

    /**
     * Read this match's private discussion as a participant or moderator.
     *
     * @response array{comments: array<array{id: int, author: string, body: string, attachment_url: string|null, created_at: string}>}
     */
    public function comments(Request $request, int $id): JsonResponse
    {
        $this->authorizeDiscussion($request->user(), $id);
        $comments = DB::table('match_comments as c')->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.match_id', $id)->orderBy('c.id')
            ->get(['c.id', 'u.name as author', 'c.body', 'c.attachment', 'c.created_at'])
            ->map(fn ($comment) => [
                'id' => $comment->id, 'author' => $comment->author, 'body' => $comment->body,
                'attachment_url' => $comment->attachment ? "/api/matches/{$id}/comments/{$comment->id}/attachment" : null,
                'created_at' => Carbon::parse($comment->created_at, 'UTC')->toISOString(),
            ]);

        return response()->json(['comments' => $comments])->header('Cache-Control', 'private, no-store');
    }

    /** Post a private comment with an optional PNG or JPEG up to 2 MiB. */
    public function comment(Request $request, int $id): Response
    {
        $this->authorizeDiscussion($request->user(), $id);
        $data = $request->validate([
            'body' => 'required|string|max:2000',
            'attachment' => 'nullable|file|max:2048|mimetypes:image/jpeg,image/png|extensions:jpg,jpeg,png|dimensions:min_width=1',
        ], __('competition.validation'));

        $path = ImageUpload::store($request, 'attachment', 'match-evidence');
        abort_if($path === false, 500, __('competition.storage'));
        try {
            DB::transaction(function () use ($id, $request, $data, $path) {
                $userId = $request->user()->id;
                PublicLimits::check('comments', $userId);
                if ($path) {
                    PublicLimits::check('attachments', $userId);
                }
                DB::table('match_comments')->insert([
                    'match_id' => $id, 'user_id' => $userId,
                    'body' => $data['body'], 'attachment' => $path, 'created_at' => now(),
                ]);
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return response()->noContent();
    }

    /** View a private match attachment. */
    public function attachment(Request $request, int $id, int $commentId): StreamedResponse
    {
        $this->authorizeDiscussion($request->user(), $id);
        $path = DB::table('match_comments')->where('match_id', $id)->where('id', $commentId)->value('attachment');
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404, __('competition.missing'));

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function authorizeDiscussion(User $user, int $id): void
    {
        $match = DB::table('matches as m')->join('competitions as c', 'c.id', '=', 'm.competition_id')
            ->where('m.id', $id)->first(['m.team_a_id', 'm.team_b_id', 'c.organizer_id']);
        abort_unless($match, 404, __('competition.missing'));
        if ($user->is_admin || $user->id === $match->organizer_id) {
            return;
        }
        $member = DB::table('team_members')->join('teams', 'teams.id', '=', 'team_members.team_id')
            ->where('user_id', $user->id)->where('teams.is_blocked', false)
            ->whereIn('team_id', [$match->team_a_id, $match->team_b_id])->exists();
        abort_unless($member, 403, __('competition.discussion'));
    }
}
