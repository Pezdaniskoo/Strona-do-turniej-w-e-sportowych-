<?php

namespace Tests\Unit;

use App\Services\Tournament;
use PHPUnit\Framework\TestCase;

class TournamentTest extends TestCase
{
    public function test_every_league_size_pairs_every_team_once_without_double_booking(): void
    {
        for ($count = 2; $count <= 32; $count++) {
            $teams = range(1, $count);
            $matches = collect(Tournament::league($teams));
            $rounds = $matches->groupBy('round');
            $this->assertCount($count - 1 + $count % 2, $rounds);
            $this->assertCount(intdiv($count * ($count - 1), 2), $matches);
            foreach ($rounds as $round) {
                $sides = $round->pluck('team_a_id')->merge($round->pluck('team_b_id'));
                $this->assertCount(2 * intdiv($count, 2), $sides->unique());
            }
            foreach ($teams as $team) {
                $opponents = $matches->where('team_a_id', $team)->pluck('team_b_id')
                    ->merge($matches->where('team_b_id', $team)->pluck('team_a_id'));
                $this->assertEqualsCanonicalizing(array_values(array_diff($teams, [$team])), $opponents->all());
            }
        }
    }

    public function test_byed_teams_advance_automatically_and_every_cup_has_exactly_one_final(): void
    {
        for ($count = 2; $count <= 32; $count++) {
            $teams = range(1, $count);
            $matches = collect();
            $size = 2 ** (int) ceil(log($count, 2));
            $initial = collect(Tournament::bracket($teams, $matches));
            $this->assertCount($size - 1, $initial);
            $this->assertCount($size - $count, $initial->where('bye', true));
            $this->assertCount(1, $initial->where('round', log($size, 2)));

            for ($round = 1; $round <= log($size, 2); $round++) {
                $slots = collect(Tournament::bracket($teams, $matches))->where('round', $round)->where('bye', false);
                foreach ($slots as $slot) {
                    $this->assertNotNull($slot['team_a_id']);
                    $this->assertNotNull($slot['team_b_id']);
                    $matches->push((object) ($slot + [
                        'id' => $matches->count() + 1, 'status' => 'finished', 'score_a' => 0, 'score_b' => 1,
                    ]));
                }
            }

            $this->assertCount($count - 1, $matches);
            $eliminated = $matches->pluck('team_a_id');
            $this->assertEqualsCanonicalizing($teams, $eliminated->push($matches->last()->team_b_id)->all());
        }
    }
}
