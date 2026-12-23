<?php

namespace App\Console\Commands;

use App\Models\Household;
use App\Support\CurrentHousehold;
use App\Support\MonthCloser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Closes the months that ended, each household by its own timezone. It runs
 * every hour. Running it late or again is safe.
 */
#[Signature('months:close')]
#[Description('Store the final standings and the prize of every month that ended')]
class CloseMonths extends Command
{
    public function handle(CurrentHousehold $current, MonthCloser $months): int
    {
        $failed = 0;

        foreach (Household::query()->lazyById() as $household) {
            if (! $current->run($household, fn (): bool => $months->tryToClose($household))) {
                $failed++;
            }
        }

        $this->info("Households that failed: {$failed}");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
