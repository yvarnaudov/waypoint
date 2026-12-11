<?php

namespace App\Enums;

/** Why a run was closed. It decides whether removing a scan or undoing a DNF may put the runner back on the course. */
enum RunEnd: string
{
    /** The runner scanned the whole course. */
    case Course = 'course';
    /** The time limit ran out. */
    case TimeLimit = 'time_limit';
    /** An organizer finished the run (gave up, back at base). */
    case Organizer = 'organizer';
    /** The organizer ended the whole race. */
    case RaceClosed = 'race_closed';
    /** The run was still open when the runner was marked DNF. */
    case Disqualified = 'disqualified';
}
