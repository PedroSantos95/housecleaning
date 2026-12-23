<?php

namespace App\Support;

use App\Models\Household;
use App\Models\Member;
use Closure;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\Auth;

/**
 * The household that scopes the current work, and the member who is acting.
 * It is the signed-in person's household unless code without one, such as a
 * job or a command, names it with `run()`.
 */
#[Scoped]
class CurrentHousehold
{
    private ?Household $household = null;

    public function get(): ?Household
    {
        return $this->household ?? Auth::user()?->member?->household;
    }

    public function id(): ?int
    {
        return $this->get()?->id;
    }

    /**
     * The acting member, or null when nobody of this household is signed in.
     */
    public function member(): ?Member
    {
        $member = Auth::user()?->member;

        return $member?->household_id === $this->id() ? $member : null;
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function run(Household $household, Closure $callback): mixed
    {
        $previous = $this->household;
        $this->household = $household;

        try {
            return $callback();
        } finally {
            $this->household = $previous;
        }
    }
}
