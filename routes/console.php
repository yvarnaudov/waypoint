<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Runs past their time limit are closed even if the runner never scans again. Needs `schedule:work` (see deploy/).
Schedule::command('race:close-expired-runs')->everyMinute()->withoutOverlapping(5);
