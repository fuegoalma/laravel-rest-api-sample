<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// housekeeping: expired tokens can't be exchanged and aren't needed for
// reuse detection, so prune them once a day (see docker/cron/entrypoint.sh
// for how `* * * * * php artisan schedule:run` drives this in the `cron`
// compose service).
Schedule::command('refresh-token:prune')->dailyAt('03:30');
