<?php

namespace App\Console\Commands;

use App\Jobs\SendTaskReminder;
use App\Models\Household;
use App\Support\HouseholdTime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Queues the daily email of each member whose chosen hour is now. It runs
 * every hour. Running it again is safe, because the job sends one a day.
 */
#[Signature('reminders:send')]
#[Description('Email the members who want a reminder at this hour about the tasks that are due')]
class SendTaskReminders extends Command
{
    public function handle(): int
    {
        $queued = 0;

        foreach (Household::query()->whereHas('membersToRemind')->lazyById() as $household) {
            $today = HouseholdTime::today($household)->toDateString();

            foreach ($household->membersToRemind()->get() as $member) {
                if ($member->reminder_hour !== null && HouseholdTime::isHourNow($household, $member->reminder_hour)) {
                    SendTaskReminder::dispatch($household->id, $member->id, $today);
                    $queued++;
                }
            }
        }

        $this->info("Members to remind: {$queued}");

        return self::SUCCESS;
    }
}
