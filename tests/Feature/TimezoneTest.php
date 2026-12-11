<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class TimezoneTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A moment given in UTC, stored the way the app stores times: in the application's own timezone. */
    private function utc(string $moment): Carbon
    {
        return Carbon::parse($moment, 'UTC')->setTimezone(config('app.timezone'));
    }

    public function test_the_application_runs_on_bulgarian_time(): void
    {
        $this->assertSame('Europe/Sofia', config('app.timezone'));
        $this->assertSame('Europe/Sofia', now()->timezoneName);
    }

    public function test_today_on_the_dashboard_is_todays_date_in_bulgaria_not_in_utc(): void
    {
        // 22:30 on 3 November in Sofia (20:30 UTC).
        Carbon::setTestNow($this->utc('2026-11-03 20:30:00'));

        // 00:30 on 4 November in Sofia is still 3 November in UTC: this race is tomorrow, not today.
        $this->competition(['name' => 'After midnight', 'date' => $this->utc('2026-11-03 22:30:00')]);
        // 12:00 on 3 November in Sofia: today.
        $this->competition(['name' => 'This noon', 'date' => $this->utc('2026-11-03 10:00:00')]);

        $this->actingAs(User::factory()->create())->get('/en')->assertInertia(fn (Assert $p) => $p->where('stats.races_today', 1));
    }

    public function test_just_after_midnight_in_bulgaria_the_new_day_has_started(): void
    {
        // 00:30 on 4 November in Sofia (22:30 UTC on the 3rd).
        Carbon::setTestNow($this->utc('2026-11-03 22:30:00'));

        $this->competition(['date' => $this->utc('2026-11-03 22:45:00')]); // 00:45 on the 4th, Sofia
        $this->competition(['date' => $this->utc('2026-11-03 12:00:00')]); // 14:00 on the 3rd, Sofia: yesterday now

        $this->actingAs(User::factory()->create())->get('/en')->assertInertia(fn (Assert $p) => $p->where('stats.races_today', 1));
    }

    public function test_a_time_entered_with_an_offset_is_stored_as_the_same_moment(): void
    {
        $this->actingAs(User::factory()->organizer()->create())->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->post('/en/administration/competitions', [
                'name' => 'Cup', 'date' => '2026-07-01T10:00:00+03:00', // summer: Sofia is UTC+3
                'type' => 'sequential', 'start_mode' => 'per_runner', 'location_visibility' => 'with_clue', 'location_penalty_percent' => 50,
            ])->assertRedirect();

        $competition = Competition::firstOrFail();
        $this->assertTrue($competition->date->equalTo(Carbon::parse('2026-07-01T07:00:00Z')));
        // As stored in the database: plain wall-clock time in Bulgaria.
        $this->assertSame('2026-07-01 10:00:00', $competition->getRawOriginal('date'));
    }

    public function test_the_shifted_clock_around_daylight_saving_still_gives_the_right_day(): void
    {
        // Sofia goes from UTC+2 to UTC+3 on 29 March 2026. 00:30 on the 29th local is 22:30 UTC on the 28th.
        Carbon::setTestNow($this->utc('2026-03-28 22:30:00'));

        $this->competition(['date' => $this->utc('2026-03-29 08:00:00')]);

        $this->actingAs(User::factory()->create())->get('/en')->assertInertia(fn (Assert $p) => $p->where('stats.races_today', 1));
    }
}
