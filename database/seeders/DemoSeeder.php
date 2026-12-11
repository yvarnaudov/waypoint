<?php

namespace Database\Seeders;

use App\Enums\CompetitionStatus;
use App\Models\Checkpoint;
use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** A small playground: staff, kids, one open and one draft competition. Email accounts share PASSWORD. */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'waypoint-demo-2026';

    public function run(): void
    {
        User::factory()->administrator()->create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => self::PASSWORD]);
        $organizer = User::factory()->organizer()->create(['name' => 'Organizer', 'email' => 'organizer@example.com', 'password' => self::PASSWORD]);

        $kids = collect([
            User::factory()->create(['name' => 'Ivan Petrov', 'email' => 'ivan@example.com', 'password' => self::PASSWORD]),
            User::factory()->create(['name' => 'Maria Georgieva', 'email' => 'maria@example.com', 'password' => self::PASSWORD]),
            User::factory()->qrOnly()->create(['name' => 'Little Peter']),
            User::factory()->qrOnly()->create(['name' => 'Little Anna']),
        ]);

        $open = Competition::factory()->create([
            'name' => 'Spring Orienteering Cup',
            'description' => 'Find all the checkpoints in the park, in order.',
            'date' => now()->addDays(7),
            'status' => CompetitionStatus::Active,
        ]);
        $this->course($open, [
            ['Old oak', 'A tree older than the town.', 42.6977, 23.3219],
            ['Stone bridge', 'Cross the water without getting wet.', 42.6985, 23.3235],
            ['Rusty fountain', 'It has not worked since before you were born.', 42.6992, 23.3250],
        ]);
        $open->competitors()->attach($kids->pluck('id')->mapWithKeys(fn ($id) => [$id => ['registered_at' => now()]]));

        Competition::factory()->freeOrder()->create([
            'name' => 'Draft: Autumn Scramble (any order)',
            'status' => CompetitionStatus::Inactive,
            'date' => now()->addDays(30),
        ]);

        $this->liveRace($kids);
        $this->finishedRace($kids);

        $this->command?->info('Seeded. Sign in as '.$organizer->email.' or admin@example.com with the password '.self::PASSWORD.'.');
    }

    /** A race in progress: one kid has finished, one is part-way, one has just started. */
    private function liveRace($kids): void
    {
        $live = Competition::factory()->started()->create([
            'name' => 'City Dash',
            'description' => 'A sprint through the old town. Find the checkpoints in order.',
            'date' => now()->subHour(),
            'started_at' => now()->subMinutes(40),
        ]);
        $this->course($live, [
            ['Clock tower', 'Look up: the hands never agree.', 42.6970, 23.3220],
            ['Market arch', 'Where bread is sold before sunrise.', 42.6978, 23.3231],
            ['Green bench', 'The only bench painted green.', 42.6986, 23.3240],
            ['Old library', 'Books, dust and a very quiet cat.', 42.6994, 23.3252],
        ]);

        foreach ([[0, 4, 31], [1, 2, 19], [2, 0, 0]] as [$i, $scans, $minutes]) {
            $kid = $kids[$i];
            $live->competitors()->attach($kid->id, ['registered_at' => now()->subDay()]);
            $run = Run::factory()->create(['competition_id' => $live->id, 'user_id' => $kid->id, 'started_at' => now()->subMinutes(38 - $i * 4), 'finished_at' => $scans === 4 ? now()->subMinutes(5) : null]);

            foreach ($live->checkpoints->take($scans) as $n => $checkpoint) {
                $run->scans()->create([
                    'checkpoint_id' => $checkpoint->id,
                    'scanned_at' => $run->started_at->copy()->addMinutes((int) round($minutes * ($n + 1) / max($scans, 1))),
                    'points_awarded' => $checkpoint->points,
                ]);
            }
        }
    }

    private function finishedRace($kids): void
    {
        $done = Competition::factory()->create(['name' => 'Winter Run', 'status' => CompetitionStatus::Finished, 'date' => now()->subDays(20)]);
        $this->course($done, [
            ['North gate', 'Where the wind starts.', 42.70, 23.32],
            ['Frozen pond', 'Walk around it, not on it.', 42.701, 23.323],
        ]);

        foreach ([[0, 14], [1, 22]] as [$i, $minutes]) {
            $done->competitors()->attach($kids[$i]->id, ['registered_at' => now()->subDays(25)]);
            $run = Run::factory()->create(['competition_id' => $done->id, 'user_id' => $kids[$i]->id, 'started_at' => now()->subDays(20), 'finished_at' => now()->subDays(20)->addMinutes($minutes)]);
            foreach ($done->checkpoints as $n => $checkpoint) {
                $run->scans()->create(['checkpoint_id' => $checkpoint->id, 'scanned_at' => $run->started_at->copy()->addMinutes((int) ($minutes / 2 * ($n + 1))), 'points_awarded' => $checkpoint->points]);
            }
        }
    }

    /** @param list<array{0: string, 1: string, 2: float, 3: float}> $points */
    private function course(Competition $competition, array $points): void
    {
        foreach ($points as $i => [$name, $clue, $lat, $lon]) {
            Checkpoint::factory()->create([
                'competition_id' => $competition->id,
                'name' => $name,
                'description' => $clue,
                'lat' => $lat,
                'lon' => $lon,
                'order' => $i + 1,
                'qr_token' => Str::random(40),
            ]);
        }
    }
}
