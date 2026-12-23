<?php

namespace App\Mail;

use App\Models\Member;
use App\Models\Task;
use App\Support\CompletionReport;
use App\Support\CompletionService;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;

/**
 * The daily email with the tasks that are overdue or due today.
 */
class TaskReminderMail extends Mailable
{
    /**
     * @param  list<Task>  $overdue
     * @param  list<Task>  $today
     * @param  string  $day  The day of the household it is sent on.
     */
    public function __construct(
        private Member $member,
        private array $overdue,
        private array $today,
        private string $day,
    ) {}

    public function envelope(): Envelope
    {
        $count = count($this->overdue) + count($this->today);

        return new Envelope(subject: $count === 1
            ? __('reminder.subject_one')
            : __('reminder.subject_other', ['count' => $count]));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.task-reminder',
            text: 'mail.task-reminder-text',
            with: [
                'name' => $this->member->name,
                'householdName' => $this->member->household->name,
                'groups' => array_filter([
                    __('today.overdue') => array_map($this->describe(...), $this->overdue),
                    __('today.today') => array_map($this->describe(...), $this->today),
                ]),
                'todayUrl' => route('dashboard'),
                // Names the account and not the member, so it needs no
                // exception to the household scope.
                'turnOffUrl' => URL::signedRoute('reminder.off', ['user' => $this->member->user_id]),
            ],
        );
    }

    /**
     * What the views show of a task: `name`, `points` and, when it is
     * overdue, `since`.
     *
     * @return array<string, mixed>
     */
    private function describe(Task $task): array
    {
        $bonus = CompletionService::bonusOn($task, $this->day);
        $dueOn = CompletionReport::nextDueOn($task);

        return [
            'name' => trim($task->emoji.' '.$task->name),
            'points' => match (true) {
                $bonus > 0 => __('task.points_with_bonus', ['points' => $task->points, 'bonus' => $bonus]),
                $task->points === 1 => __('task.points_one'),
                default => __('task.points_other', ['count' => $task->points]),
            },
            'since' => $dueOn < $this->day
                ? __('completion.overdue', ['day' => CarbonImmutable::parse($dueOn, 'UTC')->format('d/m/Y')])
                : null,
        ];
    }
}
