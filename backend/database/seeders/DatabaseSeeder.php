<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (DB::table('competitions')->where('id', -1)->exists()) {
                return;
            }

            // Negative IDs keep demo links stable and out of write routes.
            $this->teams();
            $this->competitions();
            $this->matches();
        });
    }

    private function teams(): void
    {
        $teams = [
            -1 => ['Phantom Five', 'PHM', 'cs2', 'spectre'],
            -2 => ['Neon Wolves', 'NW', 'cs2', 'nightfall'],
            -3 => ['Iron Pulse', 'IP', 'cs2', 'forge'],
            -4 => ['Void Collective', 'VOID', 'cs2', 'eclipse'],
            -5 => ['Crimson Core', 'CC', 'cs2', 'scarlet'],
            -6 => ['Frostbyte', 'FST', 'cs2', 'winter'],
            -7 => ['Astral Union', 'AU', 'cs2', 'cosmo'],
            -8 => ['Solar Shift', 'SOL', 'cs2', 'sunrise'],
            -9 => ['Nova Esports', 'NOVA', 'valorant', 'nova'],
            -10 => ['Redline', 'RED', 'valorant', 'dash'],
            -11 => ['Echo Division', 'ECHO', 'valorant', 'sonar'],
            -12 => ['Afterglow', 'AFG', 'valorant', 'flare'],
            -13 => ['Rift Guardians', 'RG', 'lol', 'sentinel'],
            -14 => ['Blue Horizon', 'BH', 'lol', 'skyline'],
        ];

        DB::table('users')->insert(['id' => -1, 'name' => 'Arena']);
        foreach ($teams as $id => [$name, $tag, $game, $captain]) {
            $players = [];
            for ($n = 0; $n < 5; $n++) {
                $players[] = ['id' => $id * 10 - $n, 'name' => $n ? "$tag $n" : $captain];
            }
            DB::table('users')->insert($players);
            while (DB::table('teams')->where('name', $name)->exists()) {
                $name .= ' (demo)';
            }
            DB::table('teams')->insert([
                'id' => $id, 'name' => $name, 'tag' => $tag, 'game_id' => $game, 'captain_id' => $id * 10,
            ]);
            foreach ($players as $player) {
                DB::table('team_members')->insert(['team_id' => $id, 'user_id' => $player['id']]);
            }
        }
    }

    private function competitions(): void
    {
        $events = [
            -1 => [
                'name' => 'Midnight Masters', 'game_id' => 'cs2', 'format' => 'cup', 'status' => 'registration',
                'description' => 'Zbierz drużynę i wejdź do gry. Puchar dla zespołów, które chcą zostawić po sobie ślad.',
                'description_en' => 'Gather your team and enter the arena. A knockout cup for squads ready to make their mark.',
                'starts_at' => '2026-11-07 17:00:00', 'registration_ends_at' => '2026-11-06 22:59:00',
                'max_teams' => 16, 'prize' => '2 000 PLN', 'teams' => [-1, -2, -3, -4, -5, -6, -7, -8],
            ],
            -2 => [
                'name' => 'Neon Circuit', 'game_id' => 'valorant', 'format' => 'league', 'status' => 'live',
                'description' => 'Cztery drużyny. Każdy punkt ma znaczenie. Śledź ligę i sprawdź, kto przejmie prowadzenie.',
                'description_en' => 'Four teams. Every point matters. Follow the league and see who takes the lead.',
                'starts_at' => '2026-10-20 17:00:00', 'registration_ends_at' => '2026-10-19 21:59:00',
                'max_teams' => 4, 'prize' => '1 000 PLN', 'teams' => [-9, -10, -11, -12],
            ],
            -3 => [
                'name' => 'Rift Rising', 'game_id' => 'lol', 'format' => 'cup', 'status' => 'registration',
                'description' => 'Nowy rozdział na Summoner’s Rift. Zbuduj zgrany zespół i sięgnij po zwycięstwo.',
                'description_en' => 'A new chapter on Summoner’s Rift. Build your squad and play for the win.',
                'starts_at' => '2026-11-14 16:00:00', 'registration_ends_at' => '2026-11-13 22:59:00',
                'max_teams' => 8, 'prize' => '1 500 PLN', 'teams' => [-13, -14],
            ],
            -4 => [
                'name' => 'First Strike', 'game_id' => 'cs2', 'format' => 'cup', 'status' => 'finished',
                'description' => 'Pierwszy puchar społeczności Arena. Zobacz wyniki i poznaj zwycięzców.',
                'description_en' => 'The first Arena community cup. Explore the results and meet the winners.',
                'starts_at' => '2026-10-18 14:00:00', 'registration_ends_at' => '2026-10-17 21:59:00',
                'max_teams' => 4, 'prize' => '500 PLN', 'teams' => [-1, -2, -3, -4],
            ],
        ];

        foreach ($events as $id => $event) {
            $teams = $event['teams'];
            unset($event['teams']);
            $open = Carbon::parse($event['registration_ends_at'])->subWeek();
            DB::table('competitions')->insert($event + [
                'id' => $id, 'organizer_id' => -1, 'min_teams' => 2, 'registration_starts_at' => $open,
            ]);
            foreach ($teams as $position => $team) {
                DB::table('registrations')->insert([
                    'id' => $id * 100 + $position, 'competition_id' => $id, 'team_id' => $team, 'created_at' => $open,
                ]);
            }
        }
    }

    private function matches(): void
    {
        $matches = [
            [-2, 1, 1, -9, -10, 13, 9, '2026-10-20 17:00:00'],
            [-2, 1, 2, -11, -12, 11, 13, '2026-10-20 18:00:00'],
            [-2, 2, 1, -9, -11, 13, 5, '2026-10-26 18:00:00'],
            [-2, 2, 2, -10, -12, null, null, '2026-10-28 18:00:00'],
            [-2, 3, 1, -9, -12, null, null, '2026-11-02 18:00:00'],
            [-2, 3, 2, -10, -11, null, null, '2026-11-02 19:00:00'],
            [-4, 1, 1, -1, -4, 2, 0, '2026-10-18 14:00:00'],
            [-4, 1, 2, -2, -3, 2, 1, '2026-10-18 14:00:00'],
            [-4, 2, 1, -1, -2, 2, 1, '2026-10-18 17:00:00'],
        ];

        foreach ($matches as $i => [$event, $round, $slot, $a, $b, $scoreA, $scoreB, $time]) {
            DB::table('matches')->insert([
                'id' => -1 - $i, 'competition_id' => $event, 'round' => $round, 'slot' => $slot,
                'team_a_id' => $a, 'team_b_id' => $b, 'scheduled_at' => $time,
                'score_a' => $scoreA, 'score_b' => $scoreB, 'status' => $scoreA === null ? 'scheduled' : 'finished',
            ]);
        }
    }
}
