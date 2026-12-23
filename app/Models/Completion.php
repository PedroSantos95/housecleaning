<?php

namespace App\Models;

use App\Support\CompletionService;
use Database\Factories\CompletionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A member did a task on a day and earned its points. The name and the points
 * are copies, so changing the task later does not change the past. Only
 * `CompletionService` creates and removes them.
 *
 * `done_on` is a calendar day such as `2027-01-05`, in the timezone of the
 * household. It is text on purpose. A date cast would add a time to it, and
 * comparisons in SQLite would then miss the last day of a period.
 *
 * @see CompletionService
 *
 * @property int $id
 * @property int $task_id
 * @property int $member_id
 * @property int $logged_by_member_id
 * @property string $task_name
 * @property int $points All it earned, with the bonus.
 * @property int $bonus_points The part of `points` for doing an overdue task.
 * @property string $done_on
 * @property string $idempotency_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Task $task
 * @property-read Member $member
 * @property-read Member $loggedBy
 */
#[Fillable(['task_id', 'member_id', 'logged_by_member_id', 'task_name', 'points', 'bonus_points', 'done_on', 'idempotency_key'])]
class Completion extends HouseholdOwnedModel
{
    /** @use HasFactory<CompletionFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * Who earned the points. It may be a member who was removed since.
     *
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Who entered the record.
     *
     * @return BelongsTo<Member, $this>
     */
    public function loggedBy(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'logged_by_member_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['points' => 'integer', 'bonus_points' => 'integer'];
    }
}
