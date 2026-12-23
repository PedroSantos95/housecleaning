<?php

namespace App\Models;

use App\Enums\InvitationRefusal;
use App\Models\Scopes\HouseholdScope;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;
use SensitiveParameter;

/**
 * A link that lets one person join the household. Only the hash of its token
 * is stored, so the link can be shown once, when it is created.
 *
 * @property int $id
 * @property int $created_by_id
 * @property int|null $member_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['created_by_id', 'member_id', 'token_hash', 'expires_at', 'accepted_at', 'revoked_at'])]
#[Hidden(['token_hash'])]
class Invitation extends HouseholdOwnedModel
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    public const int VALID_DAYS = 7;

    public static function newToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hashToken(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Invitations of any household. Only for a person who holds the link,
     * who by definition does not belong to the household yet.
     *
     * @return Builder<self>
     */
    public static function forLinkHolder(): Builder
    {
        return self::query()->withoutGlobalScope(HouseholdScope::class);
    }

    public static function findByToken(#[SensitiveParameter] string $token): ?self
    {
        return self::forLinkHolder()->where('token_hash', self::hashToken($token))->first();
    }

    /**
     * Not used, revoked or expired.
     *
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }

    /**
     * Why the person cannot join with this invitation, or null when they can.
     */
    public function refusalFor(?User $user): ?InvitationRefusal
    {
        return match (true) {
            $this->accepted_at !== null => InvitationRefusal::Used,
            $this->revoked_at !== null => InvitationRefusal::Revoked,
            $this->expires_at <= now() => InvitationRefusal::Expired,
            $user?->member !== null => InvitationRefusal::AlreadyMember,
            $this->household->isFull() => InvitationRefusal::Full,
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
