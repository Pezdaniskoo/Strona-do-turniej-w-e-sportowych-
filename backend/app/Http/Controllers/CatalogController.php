<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RecordActivity;
use App\Services\Tournament;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    /**
     * List teams, competitions, matches and current standings.
     *
     * @response array{
     *   revision: int,
     *   games: array<array{id: string, name: string, short_name: string, color: string}>,
     *   teams: array<array{id: int, demo:bool, name: string, tag: string, game_id: string, initials: string, color: string, wins: int, losses: int, members: int, captain: string, captain_id?: int, is_blocked?: bool, logo_url?: string|null, roster?: array<array{id:int,name:string}>}>,
     *   competitions: array<array{id: int, demo:bool, name: string, game_id: string, format: string, status: string, organizer_id?:int, organizer_name?:string, description: array{pl: string, en: string}, starts_at: string, registration_starts_at?:string, registration_ends_at: string, team_count: int, min_teams?:int, max_teams: int, win_points?:int, draw_points?:int, loss_points?:int, prize: string|null, featured: bool, round: int, teams: array<int>, bracket?:array<array{round:int,slot:int,team_a_id:int|null,team_b_id:int|null,bye:bool,match_id:int|null}>}>,
     *   matches: array<array{id: int, demo:bool, competition_id: int, team_a_id: int, team_b_id: int, score_a: int|null, score_b: int|null, status: string, scheduled_at: string, round: int, slot?:int, reported_by?:int|null, reported_team_id?:int|null}>,
     *   standings: array<string, array<array{team_id: int, played: int, wins: int, draws: int, losses: int, points: int}>>
     * }
     */
    public function __invoke(): JsonResponse
    {
        $revision = RecordActivity::catalogRevision();
        $standings = [];
        $players = DB::table('team_members')->join('users', 'users.id', 'team_members.user_id')
            ->get(['team_id', 'users.id', 'name'])->groupBy('team_id');
        $teams = DB::table('teams')->latest('id')
            ->get(['id', 'name', 'tag', 'game_id', 'captain_id', 'logo', 'is_blocked'])->keyBy('id');
        foreach ($teams as $team) {
            $team->demo = $team->id < 0;
            $roster = $players->get($team->id, collect());
            $team->captain = $roster->firstWhere('id', $team->captain_id)?->name;
            $team->roster = $roster->map(fn ($player) => ['id' => $player->id, 'name' => $player->name]);
            $team->members = $roster->count();
            $team->is_blocked = (bool) $team->is_blocked;
            $team->logo_url = $team->logo && ! $team->is_blocked ? "/api/teams/{$team->id}/logo?v=".crc32($team->logo) : null;
            unset($team->logo);
            $team->initials = mb_substr($team->tag, 0, 1);
            $team->color = ['#a78bfa', '#80e8c5', '#ffb36b', '#75b9fb'][abs($team->id) % 4];
            $team->wins = $team->losses = 0;
        }

        $matches = DB::table('matches')->orderBy('round')->orderBy('slot')->get([
            'id', 'competition_id', 'team_a_id', 'team_b_id', 'score_a', 'score_b', 'status',
            'scheduled_at', 'round', 'slot', 'reported_by', 'reported_team_id',
        ]);
        foreach ($matches as $match) {
            $match->demo = $match->id < 0;
            $match->scheduled_at = Carbon::parse($match->scheduled_at)->toISOString();
            if ($match->status === 'finished' && $match->score_a !== $match->score_b) {
                $winner = $match->score_a > $match->score_b ? $match->team_a_id : $match->team_b_id;
                $loser = $winner === $match->team_a_id ? $match->team_b_id : $match->team_a_id;
                $teams->get($winner)->wins++;
                $teams->get($loser)->losses++;
            }
        }

        $byCompetition = $matches->groupBy('competition_id');
        $registrations = DB::table('registrations')->orderBy('id')->get()->groupBy('competition_id');
        $events = DB::table('competitions')->join('users', 'users.id', 'competitions.organizer_id')
            ->latest('competitions.id')->get([
                'competitions.id', 'competitions.name', 'game_id', 'format', 'status', 'organizer_id',
                'users.name as organizer_name', 'description', 'description_en', 'prize', 'starts_at',
                'registration_starts_at', 'registration_ends_at', 'min_teams', 'max_teams',
                'win_points', 'draw_points', 'loss_points',
            ]);
        foreach ($events as $event) {
            $ids = $registrations->get($event->id, collect())->pluck('team_id')->all();
            $games = $byCompetition->get($event->id, collect());
            $event->demo = $event->id < 0;
            $event->teams = $ids;
            $event->team_count = count($ids);
            $event->round = $games->where('status', '!=', 'finished')->min('round') ?? $games->max('round') ?? 0;
            $event->featured = $event->status !== 'finished';
            $event->description = ['pl' => $event->description ?? '', 'en' => $event->description_en ?? $event->description ?? ''];
            unset($event->description_en);
            foreach (['registration_starts_at', 'registration_ends_at', 'starts_at'] as $date) {
                $event->$date = Carbon::parse($event->$date)->toISOString();
            }
            if ($event->format === 'league') {
                $standings[$event->id] = Tournament::standings($event, $ids, $games);
            } elseif ($event->status !== 'registration') {
                $event->bracket = Tournament::bracket($ids, $games);
            }
        }

        return response()->json([
            'revision' => $revision,
            'games' => config('catalog.games'),
            'teams' => $teams->values(),
            'competitions' => $events,
            'matches' => $matches,
            'standings' => (object) $standings,
        ]);
    }
}
