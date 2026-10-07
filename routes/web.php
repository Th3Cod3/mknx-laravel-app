<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::inertia('trial-class', 'Pending', ['title' => 'Trial classes'])->name('trial-class');
Route::inertia('schedule', 'Pending', ['title' => 'Schedule'])->name('schedule');
Route::inertia('membership', 'Pending', ['title' => 'Memberships'])->name('membership');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__ . '/settings.php';
