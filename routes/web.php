<?php

use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvitationLinkController;
use App\Http\Controllers\MemberController;
use App\Http\Middleware\EnsureUserHasHousehold;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Auth::check() ? to_route('dashboard') : Inertia::render('Welcome'))->name('home');

// The link carries the token. The page after it does not.
Route::middleware('throttle:invitations')->group(function () {
    Route::get('invitations/{token}', [InvitationLinkController::class, 'open'])->name('invitation.open');
    Route::get('invitation', [InvitationLinkController::class, 'show'])->name('invitation.show');
});
Route::delete('invitation', [InvitationLinkController::class, 'dismiss'])->name('invitation.dismiss');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('invitation', [InvitationLinkController::class, 'accept'])->name('invitation.accept');

    Route::get('welcome', [HouseholdController::class, 'create'])->name('household.create');
    Route::post('households', [HouseholdController::class, 'store'])->name('household.store');
    Route::patch('households/{household}', [HouseholdController::class, 'update'])
        ->whereNumber('household')
        ->name('household.update');

    Route::middleware(EnsureUserHasHousehold::class)->group(function () {
        // Hoje, the home screen.
        Route::inertia('dashboard', 'Dashboard')->name('dashboard');
        Route::inertia('calendar', 'calendar/Index')->name('calendar');
        Route::inertia('leaderboard', 'leaderboard/Index')->name('leaderboard');
        Route::inertia('tasks', 'tasks/Index')->name('tasks');
        Route::get('household', [HouseholdController::class, 'show'])->name('household.show');

        Route::post('invitations', [InvitationController::class, 'store'])->name('invitation.store');
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])
            ->whereNumber('invitation')
            ->name('invitation.destroy');
        Route::post('members', [MemberController::class, 'store'])->name('member.store');
        Route::patch('members/{member}', [MemberController::class, 'update'])
            ->whereNumber('member')
            ->name('member.update');
        Route::post('members/{member}/invitations', [InvitationController::class, 'storeForMember'])
            ->whereNumber('member')
            ->name('member.invite');
        Route::delete('members/{member}', [MemberController::class, 'destroy'])
            ->whereNumber('member')
            ->name('member.destroy');
    });
});

require __DIR__.'/settings.php';
