<?php

namespace App\Http\Controllers;

use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class MemberController extends Controller
{
    /**
     * Remove a member. The row stays for past records. The account is let go,
     * so the person can join or create another household.
     */
    public function destroy(Member $member): RedirectResponse
    {
        Gate::authorize('delete', $member);

        $member->update(['user_id' => null, 'removed_at' => now()]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('member.removed', ['name' => $member->name]),
        ]);

        return to_route('household.show');
    }
}
