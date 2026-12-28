<?php

use App\Http\Controllers\Auth\ImpersonationController;
use App\Http\Controllers\Development\ThemePreviewController;
use App\Http\Controllers\Memberships\MembershipController;
use App\Http\Controllers\Memberships\PlanController;
use App\Http\Controllers\PublicSite\PublicPageController;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

Route::controller(PublicPageController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('trial-class', 'trialClass')->name('trial-class');
    Route::get('schedule', 'schedule')->name('schedule');
});

Route::get('membership', [MembershipController::class, 'index'])->name('membership');

Route::delete('impersonation', [ImpersonationController::class, 'destroy'])->middleware('auth')->name('impersonation.destroy');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::resource('admin/impersonation', ImpersonationController::class)->only(['index', 'store']);

    Route::get('development/theme', [ThemePreviewController::class, 'show'])
        ->middleware(RoleMiddleware::using('admin|developer'))->name('development.theme');

    Route::prefix('staff')->group(function () {
        Route::resource('plans', PlanController::class)->only(['index', 'store']);
        Route::put('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    });
});

require __DIR__ . '/settings.php';
