<?php

use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CompletionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvitationLinkController;
use App\Http\Controllers\LeaderboardController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MonthlyPrizeController;
use App\Http\Controllers\MonthResultController;
use App\Http\Controllers\PointsProposalController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\WebManifestController;
use App\Http\Middleware\AnnounceBadges;
use App\Http\Middleware\CloseEndedMonths;
use App\Http\Middleware\EnsureUserHasHousehold;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Auth::check() ? to_route('dashboard') : Inertia::render('Welcome'))->name('home');

// Browsers ask for it without cookies, so it must not start a session.
Route::get('manifest.webmanifest', WebManifestController::class)->withoutMiddleware('web')->name('manifest');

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
    Route::patch('households/{household}/overdue-bonus', [HouseholdController::class, 'updateOverdueBonus'])
        ->whereNumber('household')
        ->name('household.overdueBonus');

    // Closing a month can earn a badge, so announcing comes after it.
    Route::middleware([EnsureUserHasHousehold::class, CloseEndedMonths::class, AnnounceBadges::class])->group(function () {
        // Hoje, the home screen.
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        // Without a month it is this one. Another is for example `2027-01`.
        Route::get('calendar/{month?}', CalendarController::class)
            ->where('month', '\d{4}-(0[1-9]|1[0-2])')
            ->name('calendar');
        Route::get('leaderboard', LeaderboardController::class)->name('leaderboard');
        Route::get('leaderboard/months', [MonthResultController::class, 'index'])->name('results');
        Route::get('leaderboard/months/{result}', [MonthResultController::class, 'show'])
            ->whereNumber('result')
            ->name('result.show');
        Route::post('results/{result}/dismissal', [MonthResultController::class, 'dismiss'])
            ->whereNumber('result')
            ->name('result.dismiss');
        // The month is part of the address, for example `2027-01`.
        Route::put('prizes/{month}', [MonthlyPrizeController::class, 'update'])
            ->where('month', '\d{4}-(0[1-9]|1[0-2])')
            ->name('prize.update');
        Route::get('household', [HouseholdController::class, 'show'])->name('household.show');

        Route::get('tasks', [TaskController::class, 'index'])->name('tasks');
        Route::post('tasks', [TaskController::class, 'store'])->name('task.store');
        Route::get('tasks/create', [TaskController::class, 'create'])->name('task.create');
        Route::post('tasks/starters', [TaskController::class, 'storeStarters'])->name('task.starters');
        Route::prefix('tasks/{task}')->whereNumber('task')->group(function () {
            Route::get('edit', [TaskController::class, 'edit'])->name('task.edit');
            Route::patch('/', [TaskController::class, 'update'])->name('task.update');
            Route::patch('deactivate', [TaskController::class, 'deactivate'])->name('task.deactivate');
            Route::patch('reactivate', [TaskController::class, 'reactivate'])->name('task.reactivate');
            Route::delete('/', [TaskController::class, 'destroy'])->name('task.destroy');
            Route::post('completions', [CompletionController::class, 'store'])->name('completion.store');
            Route::post('proposals', [PointsProposalController::class, 'store'])->name('proposal.store');
        });

        Route::get('proposals', [PointsProposalController::class, 'index'])->name('proposals');
        Route::prefix('proposals/{proposal}')->whereNumber('proposal')->group(function () {
            Route::patch('accept', [PointsProposalController::class, 'accept'])->name('proposal.accept');
            Route::patch('decline', [PointsProposalController::class, 'decline'])->name('proposal.decline');
        });

        Route::get('completions', [CompletionController::class, 'index'])->name('completions');
        Route::delete('completions/{completion}', [CompletionController::class, 'destroy'])
            ->whereNumber('completion')
            // A repeated request for a removed record is not an error.
            ->withTrashed()
            ->name('completion.destroy');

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
