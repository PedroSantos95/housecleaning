<?php

namespace App\Models;

use App\Enums\MemberColor;
use App\Enums\MemberRole;
use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'name', 'role', 'color', 'emoji', 'removed_at', 'reminder_hour'])]
class Member extends HouseholdOwnedModel
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    public const int MAX_NAME_LENGTH = 60;

    protected static function booted(): void
    {
        parent::booted();

        // Whoever takes the place of someone else did not ask for the email.
        static::updating(function (self $member): void {
            if ($member->isDirty('user_id')) {
                $member->reminder_hour = null;
            }
        });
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
