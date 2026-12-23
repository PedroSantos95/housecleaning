<?php

use App\Console\Commands\CloseMonths;
use App\Console\Commands\SendTaskReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(SendTaskReminders::class)->hourly();
Schedule::command(CloseMonths::class)->hourly();
