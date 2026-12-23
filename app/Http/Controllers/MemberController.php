<?php

namespace App\Http\Controllers;

use App\Enums\MemberRole;
use App\Http\Requests\MemberRequest;
use App\Models\Household;
use App\Models\Invitation;
use App\Models\Member;
use App\Support\CurrentHousehold;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class MemberController extends Controller
{
    /**
     * Add a person who does not use the app, by name.
     */
    public function store(MemberRequest $request, CurrentHousehold $current): RedirectResponse
    {
        $household = $current->get();

        abort_if($household === null, 404);

        $name = $request->memberName();

        $household->changeMembers(function () use ($household, $name): void {
            if ($household->isFull()) {
                throw ValidationException::withMessages(['name' => __('member.household_full')]);
            }

            $this->ensureNameIsFree($household, $name);

            $household->members()->create([
                'name' => $name,
                'role' => MemberRole::Member,
                'color' => $household->nextColor(),
            ]);
        });

        return $this->done(__('member.added', ['name' => $name]));
    }

    /**
     * Change how a member appears. The admin does it for anyone and the others
     * for themselves. Closed months keep what they copied.
     */
    public function update(MemberRequest $request, Member $member): RedirectResponse
    {
        $changes = $request->changes();

        $member->household->changeMembers(function () use ($member, $changes): void {
            // They may have been removed while this request waited.
            Gate::authorize('update', $member->refresh());

            $this->ensureNameIsFree($member->household, $changes['name'], $member);

            if (isset($changes['color']) && $member->household->hasMemberWithColor($changes['color'], $member)) {
                throw ValidationException::withMessages(['color' => __('member.color_taken')]);
            }

            $member->update($changes);
        });

        return $this->done(__('member.updated'));
    }

    /**
     * Remove a member. The row stays for past records. The account is let go,
     * so the person can join or create another household.
     */
    public function destroy(Member $member): RedirectResponse
    {
        Gate::authorize('delete', $member);

        $member->household->changeMembers(function () use ($member): void {
            // Someone may have just taken this place with a personal invitation.
            $member->refresh()->update(['user_id' => null, 'removed_at' => now()]);

            Invitation::revokeForPlace($member);
        });

        return $this->done(__('member.removed', ['name' => $member->name]));
    }

    private function ensureNameIsFree(Household $household, string $name, ?Member $except = null): void
    {
        if ($household->hasMemberNamed($name, $except)) {
            throw ValidationException::withMessages(['name' => __('member.name_taken')]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('household.show');
    }
}
