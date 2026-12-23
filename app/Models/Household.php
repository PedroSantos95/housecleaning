<?php

namespace App\Models;

use App\Enums\MemberColor;
use App\Models\Scopes\HouseholdScope;
use Database\Factories\HouseholdFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The tenant. Every other household record hangs from it through
 * `household_id`.
 *
 * @property int $id
 * @property string $name
 * @property string $timezone
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'timezone'])]
class Household extends Model
{
    /** @use HasFactory<HouseholdFactory> */
    use HasFactory;

    public const int MAX_NAME_LENGTH = 60;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timezone' => 'Europe/Lisbon',
    ];

    /**
     * The members of this household, whoever is signed in, with the removed ones.
     *
     * @return HasMany<Member, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(Member::class)->withoutGlobalScope(HouseholdScope::class);
    }

    /**
     * The members who were not removed. Removed ones only exist for past records.
     *
     * @return HasMany<Member, $this>
     */
    public function activeMembers(): HasMany
    {
        return $this->members()->whereNull('removed_at');
    }

    /**
     * Whether it has one active member for each colour of the palette.
     */
    public function isFull(): bool
    {
        return $this->activeMembers()->count() >= count(MemberColor::cases());
    }

    /**
     * The first palette colour no active member uses, or null when all are taken.
     */
    public function nextColor(): ?MemberColor
    {
        return MemberColor::firstFree($this->activeMembers()->get()->map(fn (Member $member) => $member->color));
    }
}
