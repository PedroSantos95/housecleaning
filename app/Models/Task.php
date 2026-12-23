<?php

namespace App\Models;

use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Something to do in the house. `points` is what it is worth from now on, so
 * a record copies them when it is made.
 *
 * @property int $id
 * @property string $name
 * @property string|null $emoji
 * @property int $points
 * @property int $interval_days
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Completion|null $lastCompletion
 */
#[Fillable(['name', 'emoji', 'points', 'interval_days', 'active'])]
class Task extends HouseholdOwnedModel
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    public const int MAX_NAME_LENGTH = 60;

    public const int MIN_POINTS = 1;

    public const int MAX_POINTS = 100;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'active' => true,
    ];

    /**
     * The completion on the latest day, and the newest one of that day.
     *
     * @return HasOne<Completion, $this>
     */
    public function lastCompletion(): HasOne
    {
        return $this->hasOne(Completion::class)->ofMany(['done_on' => 'max', 'id' => 'max']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'interval_days' => 'integer',
            'active' => 'boolean',
        ];
    }
}
