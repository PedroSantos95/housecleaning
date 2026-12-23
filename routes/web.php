<?php

use App\Http\Controllers\HouseholdController;
use App\Http\Middleware\EnsureUserHasHousehold;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Auth::check() ? to_route('dashboard') : Inertia::render('Welcome'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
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
    });
});

require __DIR__.'/settings.php';
