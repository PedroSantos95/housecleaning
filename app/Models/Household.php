<?php

namespace App\Models;

use App\Enums\MemberColor;
use App\Models\Scopes\HouseholdScope;
use Closure;
use Database\Factories\HouseholdFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The tenant. Every other household record hangs from it through
 * `household_id`.
 *
 * @property int $id
 * @property string $name
 * @property string $timezone
 * @property bool $overdue_bonus Whether overdue tasks are worth more. `CompletionService` has the rates.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'timezone', 'overdue_bonus'])]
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
        'overdue_bonus' => false,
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
     * The active members who want the daily email and can get it. They have an
     * account with a verified address.
     *
     * @return HasMany<Member, $this>
     */
    public function membersToRemind(): HasMany
    {
        return $this->activeMembers()
            ->whereNotNull('reminder_hour')
            ->whereHas('user', fn (Builder $query) => $query->whereNotNull('email_verified_at'));
    }

    /**
     * The tasks of this household, whoever is signed in, with the deactivated
     * ones.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->withoutGlobalScope(HouseholdScope::class);
    }

    /**
     * What was done in this household, whoever is signed in, without what was
     * undone.
     *
     * @return HasMany<Completion, $this>
     */
    public function completions(): HasMany
    {
        return $this->hasMany(Completion::class)->withoutGlobalScope(HouseholdScope::class);
    }

    /**
     * The prizes of this household, one for each month, whoever is signed in.
     *
     * @return HasMany<MonthlyPrize, $this>
     */
    public function prizes(): HasMany
    {
        return $this->hasMany(MonthlyPrize::class)->withoutGlobalScope(HouseholdScope::class);
    }

    /**
     * How the past months of this household ended, whoever is signed in.
     *
     * @return HasMany<MonthResult, $this>
     */
    public function monthResults(): HasMany
    {
        return $this->hasMany(MonthResult::class)->withoutGlobalScope(HouseholdScope::class);
    }

    /**
     * The badges of its members, whoever is signed in.
     *
     * @return HasMany<MemberBadge, $this>
     */
    public function badges(): HasMany
    {
        return $this->hasMany(MemberBadge::class)->withoutGlobalScope(HouseholdScope::class);
    }

    /**
     * Run a change to the members while no other one runs, so that the limit,
     * the colours and the names are checked against the final list.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $change
     * @return TReturn
     */
    public function changeMembers(Closure $change): mixed
    {
        return $this->whileLocked($change);
    }

    /**
     * Run a change to the tasks while no other one runs, so that the names
     * are checked against the final list.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $change
     * @return TReturn
     */
    public function changeTasks(Closure $change): mixed
    {
        return $this->whileLocked($change);
    }

    /**
     * Add or remove a record while no other one changes, so that two people
     * who mark an overdue task at once do not both get its bonus, and no month
     * closes in between. Check inside that the month is open.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $change
     * @return TReturn
     */
    public function changeCompletions(Closure $change): mixed
    {
        return $this->whileLocked($change);
    }

    /**
     * Close a month or set its prize while nothing else changes in the
     * household. Check inside that the month still takes it.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $change
     * @return TReturn
     */
    public function changeMonth(Closure $change): mixed
    {
        return $this->whileLocked($change);
    }

    /**
     * Every change above takes this same lock, so any two of them wait for
     * each other. SQLite has no row locks, so there `transaction_mode` in
     * `config/database.php` makes each transaction wait for the one before.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $change
     * @return TReturn
     */
    private function whileLocked(Closure $change): mixed
    {
        return DB::transaction(function () use ($change): mixed {
            self::query()->whereKey($this->id)->lockForUpdate()->sole();

            return $change();
        });
    }

    /**
     * Whether another active member has this name. Upper and lower case count
     * as the same, in PHP because SQLite only folds unaccented letters.
     */
    public function hasMemberNamed(string $name, ?Member $except = null): bool
    {
        $key = Str::lower(Str::squish($name));

        return $this->activeMembers()->get()->contains(
            fn (Member $member): bool => ! $member->is($except) && Str::lower(Str::squish($member->name)) === $key,
        );
    }

    /**
     * Whether another active member has this colour.
     */
    public function hasMemberWithColor(MemberColor $color, ?Member $except = null): bool
    {
        return $this->activeMembers()->where('color', $color)->whereKeyNot($except?->id)->exists();
    }

    /**
     * Whether another active task has this name, compared like the names of
     * members.
     */
    public function hasTaskNamed(string $name, ?Task $except = null): bool
    {
        $key = Str::lower(Str::squish($name));

        return $this->tasks()->where('active', true)->get()->contains(
            fn (Task $task): bool => ! $task->is($except) && Str::lower($task->name) === $key,
        );
    }

    /**
     * The name, with a number after it when an active member already has it.
     * For a person who joins with the name of their account.
     */
    public function freeMemberName(string $name): string
    {
        $free = $name;

        for ($number = 2; $this->hasMemberNamed($free); $number++) {
            $free = Str::substr($name, 0, 240).' '.$number;
        }

        return $free;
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

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['overdue_bonus' => 'boolean'];
    }
}
