<?php

namespace App\Http\Controllers;

use App\Actions\CreateHousehold;
use App\Http\Requests\HouseholdRequest;
use App\Models\Household;
use App\Support\CurrentHousehold;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HouseholdController extends Controller
{
    /**
     * Show the welcome screen, which asks for the household name.
     */
    public function create(): Response|RedirectResponse
    {
        return Gate::allows('create', Household::class)
            ? Inertia::render('household/Create')
            : to_route('dashboard');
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
     * Show the signed-in person's household.
     */
    public function show(CurrentHousehold $current): Response
    {
        return Inertia::render('household/Show', [
            'canUpdate' => Gate::allows('update', $current->get()),
        ]);
    }

    public function update(HouseholdRequest $request, Household $household): RedirectResponse
    {
        $household->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('household.renamed')]);

        return to_route('household.show');
    }
}
