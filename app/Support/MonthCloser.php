<?php

namespace App\Support;

use App\Models\Household;
use App\Models\Member;
use App\Models\MonthlyPrize;
use App\Models\MonthResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Closes the months of a household that ended: stores the final standings and
 * the prize of each one as its `MonthResult`, and awards the badges that come
 * with it. The command `months:close` and the middleware `CloseEndedMonths`
 * both come here, so this is the one place that decides when a month closes.
 */
class MonthCloser
{
    /**
     * Close every month that ended and has no result, oldest first. Months
     * close in order, all of them or none, so there is never a gap. Doing it
     * again changes nothing.
     *
     * @return int How many months this call closed.
     */
    public function close(Household $household): int
    {
        // Almost every call ends here, without taking the lock.
        if ($this->endedMonths($household) === []) {
            return 0;
        }

        return $household->changeMonth(function () use ($household): int {
            // Another request may have closed them while this one waited.
            $months = $this->endedMonths($household);

            foreach ($months as $month) {
                $this->store($household, $month);
            }

            // Everyone, because a removed member can win too.
            if ($months !== []) {
                $household->members()->get()->each(
                    fn (Member $member) => Badges::award($member->setRelation('household', $household)),
                );
            }

            return count($months);
        });
    }

    /**
     * Close the months and log a failure instead of throwing it, for callers
     * that go on without it. The next call tries again.
     */
    public function tryToClose(Household $household): bool
    {
        try {
            $this->close($household);

            return true;
        } catch (Throwable $exception) {
            // The message can have names and the prize in it, so it stays out.
            Log::error('The months of a household could not be closed.', [
                'household_id' => $household->id,
                'exception' => $exception::class,
            ]);

            return false;
        }
    }

    /**
     * The first household month is the one it was created in.
     *
     * @return list<CarbonImmutable> The first day of each month to close.
     */
    private function endedMonths(Household $household): array
    {
        $thisMonth = HouseholdTime::thisMonth($household);
        $latest = $household->monthResults()->max('month');
        $month = $latest === null
            ? HouseholdTime::firstMonth($household)
            : CarbonImmutable::parse($latest, $household->timezone)->addMonth();
        $months = [];

        for (; $month->lessThan($thisMonth); $month = $month->addMonth()) {
            $months[] = $month;
        }

        return $months;
    }

    private function store(Household $household, CarbonImmutable $month): void
    {
        $tasks = CompletionReport::tasksByMember($household, $month, $month->endOfMonth());

        $household->monthResults()->create([
            'month' => MonthlyPrize::monthKey($month),
            'prize' => MonthlyPrize::present($household, $month)['description'],
            'standings' => array_map(
                fn (array $standing): array => [...$standing, 'tasks' => $tasks[$standing['id']] ?? []],
                Leaderboard::standings($household, $month),
            ),
            'closed_at' => now(),
        ]);
    }
}
