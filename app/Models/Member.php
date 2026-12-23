<?php

namespace App\Models;

use App\Enums\MemberColor;
use App\Enums\MemberRole;
use App\Models\Scopes\HouseholdScope;
use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A person of the household. Points, colours and calendar days belong to the
 * member. The account behind it is optional.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $name
 * @property MemberRole $role
 * @property MemberColor $color
 * @property string|null $emoji
 * @property Carbon|null $removed_at
 * @property int|null $reminder_hour The hour of the daily email, in the timezone of the household. Null when it is off.
 * @property string|null $dismissed_month The latest month whose result they put away on Hoje, such as `2027-01-01`.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'name', 'role', 'color', 'emoji', 'removed_at', 'reminder_hour', 'dismissed_month'])]
class Member extends HouseholdOwnedModel
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    public const int MAX_NAME_LENGTH = 60;

    protected static function booted(): void
    {
        parent::booted();

        // Whoever takes the place of someone else did not ask for the email
        // and did not see the result.
        static::updating(function (self $member): void {
            if ($member->isDirty('user_id')) {
                $member->reminder_hour = null;
                $member->dismissed_month = null;
            }
        });

        // The badges stay with the place, like its records. The ones that
        // still wait were earned by somebody else, so nobody hears of them.
        static::updated(function (self $member): void {
            if ($member->wasChanged('user_id')) {
                $member->badges()->whereNull('announced_at')->update(['announced_at' => now()]);
            }
        });
    }

    /**
     * What this member earned, whoever is signed in.
     *
     * @return HasMany<MemberBadge, $this>
     */
    public function badges(): HasMany
    {
        return $this->hasMany(MemberBadge::class)->withoutGlobalScope(HouseholdScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasAccount(): bool
    {
        return $this->user_id !== null;
    }

    public function isAdmin(): bool
    {
        return $this->role === MemberRole::Admin;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MemberRole::class,
            'color' => MemberColor::class,
            'removed_at' => 'datetime',
            'reminder_hour' => 'integer',
        ];
    }
}
