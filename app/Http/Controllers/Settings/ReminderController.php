<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ReminderRequest;
use App\Models\User;
use App\Support\CurrentHousehold;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The daily email about tasks that are due. Each member decides about their
 * own, so no request names a member.
 */
class ReminderController extends Controller
{
    public function edit(CurrentHousehold $current): Response
    {
        $member = $current->member() ?? abort(404);

        return Inertia::render('settings/Reminders', ['hour' => $member->reminder_hour]);
    }

    public function update(ReminderRequest $request, CurrentHousehold $current): RedirectResponse
    {
        $member = $current->member() ?? abort(404);
        $hour = $request->validated('hour');

        $member->update(['reminder_hour' => $hour === null ? null : (int) $hour]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $member->reminder_hour === null
                ? __('reminder.disabled')
                : __('reminder.enabled', ['time' => sprintf('%02d:00', $member->reminder_hour)]),
        ]);

        return to_route('reminder.edit');
    }

    /**
     * Turn the reminders off from the link in an email, without signing in.
     * The signature of the link is the permission. Opening it again, or after
     * leaving the household, changes nothing.
     */
    public function turnOff(int $user): Response
    {
        User::query()->find($user)?->member?->update(['reminder_hour' => null]);

        return Inertia::render('reminder/Off');
    }
}
