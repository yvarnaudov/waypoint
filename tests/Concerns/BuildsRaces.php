<?php

namespace Tests\Concerns;

use App\Models\Checkpoint;
use App\Models\Competition;
use App\Models\User;

trait BuildsRaces
{
    /** A competition with `$checkpoints` checkpoints (order 1..n) and no runners. */
    protected function competition(callable|array $state = [], int $checkpoints = 3, string $status = 'started'): Competition
    {
        $factory = Competition::factory();
        $factory = $status === 'started' ? $factory->started() : $factory->state(['status' => $status]);
        $competition = $factory->state($state)->create();

        for ($order = 1; $order <= $checkpoints; $order++) {
            Checkpoint::factory()->create(['competition_id' => $competition->id, 'order' => $order, 'name' => "CP{$order}", 'description' => "Clue {$order}"]);
        }

        return $competition->refresh();
    }

    protected function registered(Competition $competition, ?User $user = null): User
    {
        $user ??= User::factory()->create();
        $competition->competitors()->attach($user, ['registered_at' => now()]);

        return $user;
    }

    /**
     * Starts a run over HTTP and returns the device token. Pass it to `withCookie('device', ...)` on later
     * requests; the test client encrypts cookies itself, exactly as a browser would send them back.
     */
    protected function startRun(User $user, Competition $competition): string
    {
        $this->actingAs($user)->postJson("/en/competitions/{$competition->id}/start")->assertCreated();

        return $user->runs()->where('competition_id', $competition->id)->firstOrFail()->device_token;
    }

    protected function checkpoint(Competition $competition, int $order): Checkpoint
    {
        return $competition->checkpoints()->where('order', $order)->firstOrFail();
    }
}
