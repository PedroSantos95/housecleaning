<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\ReminderController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Middleware\EnsureUserHasHousehold;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::middleware(EnsureUserHasHousehold::class)->group(function () {
        Route::get('settings/reminders', [ReminderController::class, 'edit'])->name('reminder.edit');
        Route::patch('settings/reminders', [ReminderController::class, 'update'])->name('reminder.update');
    });
});

// The link in each reminder email. It works signed out, so the signature decides.
Route::get('reminders/off/{user}', [ReminderController::class, 'turnOff'])
    ->whereNumber('user')
    ->middleware('signed')
    ->name('reminder.off');

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
