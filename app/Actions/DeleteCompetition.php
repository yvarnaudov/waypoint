<?php

namespace App\Actions;

use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Models\Competition;

class DeleteCompetition
{
    /**
     * A live race cannot be deleted from under the runners on the course.
     *
     * @throws ScanRejected
     */
    public function __invoke(Competition $competition): void
    {
        if ($competition->isStarted()) {
            throw new ScanRejected(ScanFailure::CompetitionLocked);
        }

        $competition->delete();
    }
}
