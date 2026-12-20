<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Tournament
{
    /** Rotate around a fixed team, skipping any null opponent. */
    public static function league(array $teamIds): array
    {
        if (count($teamIds) % 2) {
            $teamIds[] = null;
        }
        $size = count($teamIds);
        $fixtures = [];
        for ($round = 1; $round < $size; $round++) {
            $slot = 0;
            for ($i = 0; $i < $size / 2; $i++) {
                $a = $teamIds[$i];
                $b = $teamIds[$size - 1 - $i];
                if ($a === null || $b === null) {
                    continue;
                }
                if ($i === 0 && $round % 2 === 0) {
                    [$a, $b] = [$b, $a];
                }
                $fixtures[] = [
                    'round' => $round, 'slot' => ++$slot,
                    'team_a_id' => $a, 'team_b_id' => $b,
                ];
            }
            $last = array_pop($teamIds);
            array_splice($teamIds, 1, 0, [$last]);
        }

        return $fixtures;
    }

    /** Mirror registration seeds to award byes to the earliest entrants. */
    public static function bracket(array $teamIds, Collection $matches): array
    {
        $seeds = [1, 2];
        while (count($seeds) < count($teamIds)) {
            $sum = 2 * count($seeds) + 1;
            $pairs = [];
            foreach ($seeds as $seed) {
                $pairs[] = $seed;
                $pairs[] = $sum - $seed;
            }
            $seeds = $pairs;
        }

        $sides = array_map(fn ($seed) => $teamIds[$seed - 1] ?? null, $seeds);
        $bySlot = $matches->keyBy(fn ($match) => $match->round.'-'.$match->slot);
        $bracket = [];
        for ($round = 1; count($sides) > 1; $round++) {
            $winners = [];
            foreach (array_chunk($sides, 2) as $index => [$a, $b]) {
                $slot = $index + 1;
                $match = $bySlot->get($round.'-'.$slot);
                $bye = $round === 1 && $b === null;
                $bracket[] = [
                    'round' => $round, 'slot' => $slot, 'team_a_id' => $a, 'team_b_id' => $b,
                    'bye' => $bye, 'match_id' => $match?->id,
                ];
                $winner = $bye ? $a : null;
                if ($match?->status === 'finished') {
                    $winner = $match->score_a > $match->score_b ? $a : $b;
                }
                $winners[] = $winner;
            }
            $sides = $winners;
        }

        return $bracket;
    }

    /** Hold the competition lock while pairing winners. */
    public static function schedule(object $competition): void
    {
        $ids = DB::table('registrations')->where('competition_id', $competition->id)
            ->orderBy('id')->pluck('team_id')->all();
        $fixtures = $competition->format === 'league'
            ? self::league($ids)
            : self::bracket($ids, DB::table('matches')->where('competition_id', $competition->id)->get());

        $start = Carbon::parse($competition->starts_at, 'UTC');
        $rows = [];
        foreach ($fixtures as $fixture) {
            if (isset($fixture['match_id']) || ! isset($fixture['team_a_id'], $fixture['team_b_id'])) {
                continue;
            }
            $rows[] = [
                'competition_id' => $competition->id,
                'team_a_id' => $fixture['team_a_id'], 'team_b_id' => $fixture['team_b_id'],
                'round' => $fixture['round'], 'slot' => $fixture['slot'],
                'scheduled_at' => $start->copy()->addHours($fixture['round'] - 1),
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('matches')->insert($chunk);
        }
    }

    public static function standings(object $competition, array $teamIds, Collection $matches): array
    {
        $rows = [];
        foreach ($teamIds as $id) {
            $rows[$id] = ['team_id' => $id, 'played' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0, 'points' => 0];
        }
        foreach ($matches->where('status', 'finished') as $match) {
            $result = $match->score_a <=> $match->score_b;
            foreach ([$match->team_a_id => $result, $match->team_b_id => -$result] as $id => $outcome) {
                [$column, $points] = match ($outcome) {
                    1 => ['wins', $competition->win_points],
                    0 => ['draws', $competition->draw_points],
                    -1 => ['losses', $competition->loss_points],
                };
                $rows[$id]['played']++;
                $rows[$id][$column]++;
                $rows[$id]['points'] += $points;
            }
        }

        // Stable sort preserves registration order for tied teams.
        usort($rows, fn ($a, $b) => [$b['points'], $b['wins']] <=> [$a['points'], $a['wins']]);

        return $rows;
    }
}
