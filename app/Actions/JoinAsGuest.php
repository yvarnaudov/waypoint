<?php

namespace App\Actions;

use App\Enums\CompetitionStatus;
use App\Enums\Role;
use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a guest account for a competition's join link and registers it for that race. Guests have no email and
 * no password: they stay signed in on their phone, and an organizer can issue a QR login card if they lose it.
 */
class JoinAsGuest
{
    public function __construct(private RegisterForCompetition $register)
    {
    }

    /** @throws ScanRejected */
    public function __invoke(Competition $competition, string $name): User
    {
        return DB::transaction(function () use ($competition, $name) {
            // Lock the competition so two kids joining at the same moment cannot both take the last place.
            $competition = Competition::whereKey($competition->id)->lockForUpdate()->firstOrFail();

            if ($competition->guest_token === null || $competition->status !== CompetitionStatus::Active) {
                throw new ScanRejected(ScanFailure::RegistrationClosed);
            }
            if (User::where('guest_of_competition_id', $competition->id)->count() >= $competition->guest_limit) {
                throw new ScanRejected(ScanFailure::GuestLimitReached);
            }

            $user = new User(['name' => $name]);
            $user->role = Role::Competitor;
            $user->password = Str::random(40); // never used: guests sign in by staying signed in, or by a QR card
            $user->guest_of_competition_id = $competition->id;
            $user->save();

            ($this->register)($user, $competition);

            return $user;
        });
    }
}
