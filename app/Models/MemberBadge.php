<?php

namespace App\Models;

use App\Enums\Badge;
use App\Support\Badges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Support\Carbon;

/**
 * A badge a member earned. It gives no points and is kept when the record that
 * earned it is removed. Only `Badges` creates them.
 *
 * @see Badges
 *
 * @property int $id
 * @property int $member_id
 * @property Badge $badge
 * @property string $earned_on A day of the household such as `2027-01-05`.
 * @property Carbon|null $announced_at Null while it waits for its owner to open the app.
 */
#[Fillable(['member_id', 'badge', 'earned_on', 'announced_at'])]
class MemberBadge extends HouseholdOwnedModel
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['badge' => Badge::class, 'announced_at' => 'datetime'];
    }
}
