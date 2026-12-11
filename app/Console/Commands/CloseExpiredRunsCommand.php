<?php

namespace App\Console\Commands;

use App\Actions\CloseExpiredRuns;
use Illuminate\Console\Command;

class CloseExpiredRunsCommand extends Command
{
    protected $signature = 'race:close-expired-runs';

    protected $description = 'Close the runs of live races whose time limit has passed';

    public function handle(CloseExpiredRuns $close): int
    {
        $closed = $close();

        $this->info("Closed {$closed} expired ".($closed === 1 ? 'run' : 'runs').'.');

        return self::SUCCESS;
    }
}
