<?php

use App\Http\Controllers\Admin\AllocationRunController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\MyContributionsController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    // Brute-force protection: 5 attempts per minute per IP.
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', fn () => Inertia::render('Home'))->name('home');

    Route::get('/contributions', [MyContributionsController::class, 'index'])->name('contributions.index');
    // Public reference only ("c_" + lowercase ULID). Anything else, such as an
    // internal numeric id, does not match the route and is a 404.
    Route::get('/contributions/{reference}', [MyContributionsController::class, 'show'])
        ->where('reference', 'c_[0-9a-z]{26}')
        ->name('contributions.show');
});

Route::middleware(['auth', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/pools/{pool}/allocation-runs', [AllocationRunController::class, 'index'])
        ->name('allocation-runs.index');
    Route::post('/pools/{pool}/allocation-runs', [AllocationRunController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('allocation-runs.store');
});
