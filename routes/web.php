<?php

use App\Http\Controllers\Auth\ImpersonationController;
use App\Http\Controllers\Billing\MollieWebhookController;
use App\Http\Controllers\Billing\PaymentController;
use App\Http\Controllers\Development\ThemePreviewController;
use App\Http\Controllers\Members\MemberDashboardController;
use App\Http\Controllers\Members\WordPressImportController;
use App\Http\Controllers\Members\WordPressRegistrationController;
use App\Http\Controllers\Memberships\CheckoutController;
use App\Http\Controllers\Memberships\MembershipController;
use App\Http\Controllers\Memberships\PlanController;
use App\Http\Controllers\PublicSite\PublicPageController;
use App\Http\Middleware\LogMollieWebhook;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

Route::controller(PublicPageController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('trial-class', 'trialClass')->name('trial-class');
    Route::get('schedule', 'schedule')->name('schedule');
});

Route::get('membership', [MembershipController::class, 'index'])->name('membership');

Route::post('billing/mollie/webhook', [MollieWebhookController::class, 'handle'])
    ->middleware([LogMollieWebhook::class, 'throttle:60,1'])
    ->name('billing.mollie.webhook');

Route::delete('impersonation', [ImpersonationController::class, 'destroy'])
    ->middleware('auth')
    ->name('impersonation.destroy');

Route::prefix('checkout')->name('checkout.')->group(function () {
    Route::get('start', [CheckoutController::class, 'start'])->name('start');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('/', [CheckoutController::class, 'create'])->name('create');
        Route::post('/', [CheckoutController::class, 'store'])->name('store');

        Route::prefix('{checkout}/purchases/{purchase}')->scopeBindings()->group(function () {
            Route::get('pay', [PaymentController::class, 'pay'])->name('pay');
            Route::post('pay', [PaymentController::class, 'begin'])->name('begin');
            Route::delete('pay', [PaymentController::class, 'cancel'])->name('cancel');
            Route::get('return', [PaymentController::class, 'complete'])->name('return');
        });
    });
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [MemberDashboardController::class, 'index'])->name('dashboard');

    Route::middleware(RoleMiddleware::using('admin'))->prefix('admin/wordpress-import')->group(function () {
        Route::get('/', [WordPressImportController::class, 'index'])->name('wordpress-import.index');
        Route::post('sync', [WordPressImportController::class, 'sync'])
            ->middleware('throttle:3,1')
            ->name('wordpress-import.sync');
        Route::post('preview', [WordPressImportController::class, 'preview'])
            ->middleware('throttle:10,1')
            ->name('wordpress-import.preview');
        Route::post('confirm', [WordPressImportController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('wordpress-import.store');
        Route::get('registrations', [WordPressRegistrationController::class, 'index'])
            ->name('wordpress-import.registrations');
        Route::patch('registrations', [WordPressRegistrationController::class, 'bulk'])
            ->middleware('throttle:10,1')
            ->name('wordpress-import.bulk');
        Route::patch('payer', [WordPressRegistrationController::class, 'payer'])
            ->middleware('throttle:30,1')
            ->name('wordpress-import.payer');
        Route::get('registrations/{registration}', [WordPressRegistrationController::class, 'show'])
            ->name('wordpress-import.details');
        Route::patch('registrations/{registration}', [WordPressRegistrationController::class, 'update'])
            ->middleware('throttle:30,1')
            ->name('wordpress-import.resolve');
    });

    Route::resource('admin/impersonation', ImpersonationController::class)->only(['index', 'store']);

    Route::get('development/theme', [ThemePreviewController::class, 'show'])
        ->middleware(RoleMiddleware::using('admin|developer'))
        ->name('development.theme');

    Route::prefix('staff')->group(function () {
        Route::resource('plans', PlanController::class)->only(['index', 'store']);
        Route::put('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    });
});

require __DIR__ . '/settings.php';
