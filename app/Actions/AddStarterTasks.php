<?php

namespace App\Actions;

use App\Enums\TaskFrequency;
use App\Models\Household;

class AddStarterTasks
{
    /**
     * Give a household without tasks one example for each frequency. Returns
     * false, and adds nothing, when it already has a task.
     */
    public function handle(Household $household): bool
    {
        return $household->changeTasks(function () use ($household): bool {
            if ($household->tasks()->exists()) {
                return false;
            }

            $household->tasks()->createMany([
                ['name' => __('task.starter_bed'), 'emoji' => '🛏️', 'points' => 1, 'interval_days' => TaskFrequency::Daily->value],
                ['name' => __('task.starter_plants'), 'emoji' => '🪴', 'points' => 2, 'interval_days' => TaskFrequency::Weekly->value],
                ['name' => __('task.starter_bathroom'), 'emoji' => '🚿', 'points' => 8, 'interval_days' => TaskFrequency::Biweekly->value],
                ['name' => __('task.starter_bedsheets'), 'emoji' => '🧺', 'points' => 4, 'interval_days' => TaskFrequency::Monthly->value],
                ['name' => __('task.starter_car'), 'emoji' => '🚗', 'points' => 15, 'interval_days' => TaskFrequency::Quarterly->value],
            ]);

            return true;
        });
    }
}
