<?php

namespace App\Http\Controllers;

use App\Actions\CreateHousehold;
use App\Http\Requests\HouseholdRequest;
use App\Models\Household;
use App\Models\Invitation;
use App\Models\Member;
use App\Support\CurrentHousehold;
use App\Support\PendingInvitation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HouseholdController extends Controller
{
    /**
     * Show the welcome screen, which asks for the household name. A person who
     * opened an invitation decides about that first.
     */
    public function create(Request $request, PendingInvitation $pending): Response|RedirectResponse
    {
        return match (true) {
            Gate::denies('create', Household::class) => to_route('dashboard'),
            $pending->get($request->user()) !== null => to_route('invitation.show'),
            default => Inertia::render('household/Create'),
        };
    }

    public function store(HouseholdRequest $request, CreateHousehold $createHousehold): RedirectResponse
    {
        try {
            $createHousehold->handle($request->user(), $request->validated('name'));
        } catch (UniqueConstraintViolationException) {
            // The same person created a household at the same moment.
            abort(403);
        }

        return to_route('dashboard');
    }

    /**
     * Show the signed-in person's household. Only the admin gets the
     * invitations.
     */
    public function show(CurrentHousehold $current): Response
    {
        $household = $current->get();

        abort_if($household === null, 404);

        return Inertia::render('household/Show', [
            'canUpdate' => Gate::allows('update', $household),
            'members' => $household->activeMembers()->orderBy('id')->get()->map(fn (Member $member): array => [
                ...$member->only(['id', 'name', 'role', 'color', 'emoji']),
                'hasAccount' => $member->hasAccount(),
                'canUpdate' => Gate::allows('update', $member),
                'canRemove' => Gate::allows('delete', $member),
            ]),
            'invitations' => Gate::allows('viewAny', Invitation::class)
                ? Invitation::query()->pending()->orderBy('expires_at')->orderBy('id')->get(['id', 'member_id', 'expires_at'])
                : null,
            'isFull' => $household->isFull(),
        ]);
    }

    public function update(HouseholdRequest $request, Household $household): RedirectResponse
    {
        $household->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('household.renamed')]);

        return to_route('household.show');
    }
}
