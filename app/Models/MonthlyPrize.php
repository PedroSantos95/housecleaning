<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\MonthlyPrizeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What the winner of a month gets, in the words of the admin. A household has
 * one for each month at most.
 *
 * `month` is the first day of the month, such as `2027-01-01`. It is text for
 * the same reason as `done_on` in `Completion`. Write it with `monthKey()`.
 *
 * @property int $id
 * @property string $month
 * @property string $description
 * @property int $updated_by_member_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at When the text last changed.
 * @property-read Member $updatedBy
 */
#[Fillable(['month', 'description', 'updated_by_member_id'])]
class MonthlyPrize extends HouseholdOwnedModel
{
    /** @use HasFactory<MonthlyPrizeFactory> */
    use HasFactory;

    public const int MAX_DESCRIPTION_LENGTH = 120;

    /**
     * @param  CarbonInterface  $day  Any day of the month, in the timezone of the household.
     */
    public static function monthKey(CarbonInterface $day): string
    {
        return $day->format('Y-m-01');
    }

    /**
     * The prize of a month for the screens, also when there is none yet.
     *
     * @param  CarbonInterface  $day  Any day of the month, in the timezone of the household.
     * @return array{month: string, description: string|null, updated_at: Carbon|null}
     */
    public static function present(Household $household, CarbonInterface $day): array
    {
        $prize = $household->prizes()->where('month', self::monthKey($day))->first();

        return [
            'month' => $day->format('Y-m'),
            'description' => $prize?->description,
            'updated_at' => $prize?->updated_at,
        ];
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'updated_by_member_id');
    }
}
