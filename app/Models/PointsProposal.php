<?php

namespace App\Models;

use App\Enums\ProposalStatus;
use Database\Factories\PointsProposalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member thinks a task should be worth other points. The admin decides.
 * Change proposals inside `$household->changeTasks()`, so that each is decided
 * once and a member has one open proposal for a task at most.
 *
 * @property int $id
 * @property int $task_id
 * @property int $member_id
 * @property int $points
 * @property string|null $reason
 * @property ProposalStatus $status
 * @property int|null $decided_by_member_id
 * @property Carbon|null $decided_at When it stopped being open.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Task $task
 * @property-read Member $member
 * @property-read Member|null $decidedBy
 */
#[Fillable(['task_id', 'member_id', 'points', 'reason', 'status', 'decided_by_member_id', 'decided_at'])]
class PointsProposal extends HouseholdOwnedModel
{
    /** @use HasFactory<PointsProposalFactory> */
    use HasFactory;

    public const int MAX_REASON_LENGTH = 200;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => ProposalStatus::Open->value,
    ];

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', ProposalStatus::Open);
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * Who proposed it. It may be a member who was removed since.
     *
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'decided_by_member_id');
    }

    /**
     * The values that end an open proposal.
     *
     * @return array<string, mixed>
     */
    public static function decision(ProposalStatus $status, ?Member $by): array
    {
        return ['status' => $status, 'decided_by_member_id' => $by?->id, 'decided_at' => now()];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'status' => ProposalStatus::class,
            'decided_at' => 'datetime',
        ];
    }
}
