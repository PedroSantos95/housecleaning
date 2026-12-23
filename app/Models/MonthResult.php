<?php

namespace App\Models;

use App\Support\HouseholdTime;
use App\Support\Leaderboard;
use App\Support\MonthCloser;
use Database\Factories\MonthResultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * How a month ended: the final standings and the prize, copied when it was
 * closed. It never changes, and a month with a result takes no more records.
 * Only `MonthCloser` creates them.
 *
 * `month` is the first day of the month, written like the one of
 * `MonthlyPrize`.
 *
 * Each row of `standings` is a row of `Leaderboard::standings()` with the
 * tasks of that member from `CompletionReport::tasksByMember()`. The members
 * with `isLeader` won.
 *
 * @see MonthCloser
 *
 * @phpstan-import-type Standing from Leaderboard
 *
 * @phpstan-type DoneTask array{id: int, name: string, emoji: string|null, count: int, points: int}
 * @phpstan-type FinalStanding array{id: int, name: string, color: string, emoji: string|null, points: int, position: int, isLeader: bool, isRemoved: bool, tasks: list<DoneTask>}
 *
 * @property int $id
 * @property string $month
 * @property string|null $prize
 * @property list<FinalStanding> $standings
 * @property Carbon $closed_at
 */
#[Fillable(['month', 'prize', 'standings', 'closed_at'])]
class MonthResult extends HouseholdOwnedModel
{
    /** @use HasFactory<MonthResultFactory> */
    use HasFactory;

    /** For how many days of the next month Hoje shows the result. */
    public const int DAYS_ON_TODAY = 7;

    public $timestamps = false;

    protected static function booted(): void
    {
        parent::booted();

        $refuse = fn () => throw new LogicException('The result of a month never changes.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * The result of last month for a member on Hoje. It is null after the
     * first days of the month, and once the member dismissed it.
     */
    public static function toAnnounce(Member $member): ?self
    {
        $today = HouseholdTime::today($member->household);
        $lastMonth = MonthlyPrize::monthKey(HouseholdTime::thisMonth($member->household)->subMonth());

        if ($today->day > self::DAYS_ON_TODAY || $member->dismissed_month >= $lastMonth) {
            return null;
        }

        return $member->household->monthResults()->where('month', $lastMonth)->first();
    }

    /**
     * The result for the screens. The tasks of each member stay out, and
     * `MonthRecap` reads them.
     *
     * @return array{id: int, month: string, prize: string|null, standings: list<Standing>}
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'month' => substr($this->month, 0, 7),
            'prize' => $this->prize,
            'standings' => array_map(function (array $standing): array {
                unset($standing['tasks']);

                return $standing;
            }, $this->standings),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['standings' => 'array', 'closed_at' => 'datetime'];
    }
}
