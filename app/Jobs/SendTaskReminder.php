<?php

namespace App\Jobs;

use App\Mail\TaskReminderMail;
use App\Models\Household;
use App\Models\Member;
use App\Models\TaskReminder;
use App\Support\CompletionReport;
use App\Support\CurrentHousehold;
use App\Support\HouseholdTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one member the email about the tasks that are overdue or due today.
 * It sends nothing when there are none, or when the member stopped wanting it
 * since the job was queued.
 */
class SendTaskReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * @param  string  $day  The day of the household the reminder is for, such as `2027-01-05`.
     */
    public function __construct(
        public int $householdId,
        public int $memberId,
        public string $day,
    ) {}

    public function handle(CurrentHousehold $current): void
    {
        $household = Household::query()->find($this->householdId);
        $member = $household?->membersToRemind()->find($this->memberId);

        // A job that waited until the next day is too late. That day has its own.
        if ($household === null || $member === null || HouseholdTime::today($household)->toDateString() !== $this->day) {
            return;
        }

        $current->run($household, fn () => $this->remind($household, $member));
    }

    private function remind(Household $household, Member $member): void
    {
        ['overdue' => $overdue, 'today' => $today] = CompletionReport::dueTasks($household);

        if ($member->user === null || ($overdue === [] && $today === [])) {
            return;
        }

        // Saved before sending and kept when sending fails. A mail server can
        // accept an email and still answer with an error, so trying again
        // could send two.
        $reminder = TaskReminder::query()->createOrFirst(['member_id' => $member->id, 'sent_on' => $this->day]);

        if (! $reminder->wasRecentlyCreated) {
            return;
        }

        try {
            Mail::to($member->user->email)->send(new TaskReminderMail($member, $overdue, $today, $this->day));
        } catch (Throwable) {
            // The message of the error can have the address in it, so it
            // stays out of the log and of the failed jobs.
            Log::error('A task reminder could not be sent.', ['member_id' => $member->id]);
        }
    }
}
