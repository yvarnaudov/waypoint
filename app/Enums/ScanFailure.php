<?php

namespace App\Enums;

/** Every reason a race action (register, start, scan, reveal, status change) can be refused. The value is a stable code for the client. */
enum ScanFailure: string
{
    case CompetitionNotStarted = 'competition_not_started';
    case NotRegistered = 'not_registered';
    case RunNotStarted = 'run_not_started';
    case RunFinished = 'run_finished';
    case AlreadyScanned = 'already_scanned';
    case DeviceMissing = 'device_missing';
    case DeviceMismatch = 'device_mismatch';
    case TimeLimitExceeded = 'time_limit_exceeded';
    case PreviousCheckpointsMissing = 'previous_checkpoints_missing';
    case RegistrationClosed = 'registration_closed';
    case AlreadyStarted = 'already_started';
    case ClueNotUnlocked = 'clue_not_unlocked';
    case LocationAlwaysVisible = 'location_always_visible';
    case LocationNeverShown = 'location_never_shown';
    case NoHint = 'no_hint';
    case GuestLimitReached = 'guest_limit_reached';
    case InvalidStatusChange = 'invalid_status_change';
    case NoCheckpoints = 'no_checkpoints';
    case RaceUnderway = 'race_underway';
    case CompetitionLocked = 'competition_locked';
    case RunnerHasStarted = 'runner_has_started';
    case CannotDeleteSelf = 'cannot_delete_self';
    case CannotRemoveSelf = 'cannot_remove_self';
    case LastAdministrator = 'last_administrator';
    case RunNotCorrectable = 'run_not_correctable';
    case NotDisqualified = 'not_disqualified';
    case AlreadyDisqualified = 'already_disqualified';
    case InvalidScanTime = 'invalid_scan_time';
    case ScanTooOld = 'scan_too_old';
    case LocationRequired = 'location_required';
    case TooFarFromCheckpoint = 'too_far_from_checkpoint';

    /** @param array<string, mixed> $context values to put into the message, e.g. the distance for TooFarFromCheckpoint */
    public function message(array $context = []): string
    {
        return match ($this) {
            self::CompetitionNotStarted => __('Competition is not started'),
            self::NotRegistered => __('You are not registered for this competition'),
            self::RunNotStarted => __('You have not started this competition'),
            self::RunFinished => __('Your run is already finished'),
            self::AlreadyScanned => __('You have already registered on this checkpoint'),
            self::DeviceMissing => __('Device not found'),
            self::DeviceMismatch => __('The device used is not the same. Ask an organizer to reset your phone.'),
            self::TimeLimitExceeded => __('Time limit exceeded'),
            self::PreviousCheckpointsMissing => __('You have to register on previous checkpoints'),
            self::RegistrationClosed => __('Registration for this competition is closed'),
            self::AlreadyStarted => __('You have already started this competition'),
            self::ClueNotUnlocked => __('This checkpoint is not unlocked yet'),
            self::LocationAlwaysVisible => __('The location of this checkpoint is already visible'),
            self::LocationNeverShown => __('Checkpoint locations are not shown in this competition'),
            self::GuestLimitReached => __('This competition has no more places for guests. Ask an organizer.'),
            self::NoHint => __('This checkpoint has no hint'),
            self::InvalidStatusChange => __('The competition cannot move to that status'),
            self::NoCheckpoints => __('Add at least one checkpoint before starting the competition'),
            self::RaceUnderway => __('Runners have already started, so the start can no longer be undone. Finish the race instead.'),
            self::CompetitionLocked => __('The competition has already started, so this can no longer be changed'),
            self::RunnerHasStarted => __('This runner has already started and cannot be removed'),
            self::CannotDeleteSelf => __('You cannot delete your own account'),
            self::CannotRemoveSelf => __('You cannot remove yourself from the organization'),
            self::LastAdministrator => __('The organization needs at least one administrator. Make someone else an administrator first.'),
            self::RunNotCorrectable => __('Results can only be corrected once the race has started'),
            self::NotDisqualified => __('This runner is not disqualified'),
            self::AlreadyDisqualified => __('This runner is already disqualified'),
            self::InvalidScanTime => __('The scan time is not valid for this run'),
            self::ScanTooOld => __('This scan is too old to be accepted'),
            self::LocationRequired => __('This race checks where you are. Turn on location for this site and scan again.'),
            self::TooFarFromCheckpoint => __('You are about :m m from the checkpoint. Get closer and scan again.', ['m' => $context['distance_m'] ?? '?']),
        };
    }
}
