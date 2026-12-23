<?php

namespace App\Models;

use App\Models\Scopes\HouseholdScope;
use App\Support\CurrentHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Base for every model that belongs to a household. Queries, including route
 * model binding, only see the current household. Without a current household
 * they see nothing.
 *
 * @property int $household_id
 * @property-read Household $household
 */
abstract class HouseholdOwnedModel extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new HouseholdScope);

        static::creating(function (self $model): void {
            $currentId = app(CurrentHousehold::class)->id();

            $model->household_id ??= $currentId ?? throw new LogicException(
                sprintf('%s needs a household.', $model::class),
            );

            if ($currentId !== null && $model->household_id !== $currentId) {
                throw new LogicException(
                    sprintf('%s cannot be created for another household.', $model::class),
                );
            }
        });

        static::updating(function (self $model): void {
            if ($model->isDirty('household_id')) {
                throw new LogicException(
                    sprintf('%s cannot move to another household.', $model::class),
                );
            }
        });
    }

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
