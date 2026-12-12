<?php

namespace App\Providers;

use App\Actions\BuildRanking;
use App\Enums\Role;
use App\Events\CompetitionEvent;
use App\Events\CompetitionStatusChanged;
use App\Events\RunFinished;
use App\Events\RunStarted;
use App\Events\ScanRecorded;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: one answer per request or queued job, never carried over to the next one.
        $this->app->scoped(CurrentOrganization::class);
    }

    public function boot(): void
    {
        // Every race event (scan, start, finish, correction, status) changes the ranking. These events are dispatched
        // after their transaction commits, so the cached ranking is dropped only once the change is visible.
        // (Listed one by one: the dispatcher matches a listener to an event's class and interfaces, not to its parent.)
        Event::listen(
            [ScanRecorded::class, RunStarted::class, RunFinished::class, CompetitionStatusChanged::class],
            fn (CompetitionEvent $event) => BuildRanking::forget($event->competitionId),
        );

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(8)->letters()->numbers()->uncompromised()
            : Password::min(8));

        // Not a model policy: Gate would look for a policy on the Role enum and find none. Administrators assign
        // any role; organizers can only create competitors, so nobody can promote themselves or a friend.
        Gate::define('assign-role', fn (User $actor, Role $role) => $actor->isAdmin() || ($actor->isOrganizer() && $role === Role::Competitor));

        // Signed-in users get their own bucket. Visitors who are not signed in share one per IP, and a room of kids
        // signing in from one venue Wi-Fi all look like the same visitor, so that bucket is much larger.
        RateLimiter::for('web', fn (Request $request) => $request->user()
            ? Limit::perMinute(120)->by($request->user()->getKey())
            : Limit::perMinute(600)->by($request->ip()));

        RateLimiter::for('scan', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->getKey() ?: $request->ip()));

        // Kids at one event often share a venue Wi-Fi (one IP), so this is generous; the per-competition guest limit is the real cap.
        RateLimiter::for('guest-join', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
    }
}
