<?php

use App\Http\Controllers\Auth\ImpersonationController;
use App\Http\Controllers\Development\ThemePreviewController;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

Route::inertia('/', 'Welcome')->name('home');
Route::inertia('trial-class', 'Pending', ['title' => 'Trial classes'])->name('trial-class');
Route::inertia('schedule', 'Pending', ['title' => 'Schedule'])->name('schedule');
Route::inertia('membership', 'Pending', ['title' => 'Memberships'])->name('membership');

Route::delete('impersonation', [ImpersonationController::class, 'destroy'])->middleware('auth')->name('impersonation.destroy');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::resource('admin/impersonation', ImpersonationController::class)->only(['index', 'store']);

    Route::get('development/theme', ThemePreviewController::class)
        ->middleware(RoleMiddleware::using('admin|developer'))->name('development.theme');
});

require __DIR__ . '/settings.php';
