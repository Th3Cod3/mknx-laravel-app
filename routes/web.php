<?php

use App\Http\Controllers\Auth\ImpersonationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::inertia('trial-class', 'Pending', ['title' => 'Trial classes'])->name('trial-class');
Route::inertia('schedule', 'Pending', ['title' => 'Schedule'])->name('schedule');
Route::inertia('membership', 'Pending', ['title' => 'Memberships'])->name('membership');

Route::delete('impersonation', [ImpersonationController::class, 'destroy'])->middleware('auth')->name('impersonation.destroy');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::resource('admin/impersonation', ImpersonationController::class)->only(['index', 'store']);
});

require __DIR__ . '/settings.php';
