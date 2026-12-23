<?php

namespace App\Models\Scopes;

use App\Support\CurrentHousehold;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * @implements Scope<Model>
 */
class HouseholdScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $householdId = app(CurrentHousehold::class)->id();

        if ($householdId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('household_id'), $householdId);
    }
}
