<?php

use App\Console\Commands\Billing\SyncSubscriptions;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (config('features.migration_mode')) {
    Schedule::command('billing:sync-subscriptions --origin=wordpress --apply --no-interaction')
        ->everyMinute()
        ->when(fn () => now()->minute === 0 || Cache::has(SyncSubscriptions::REQUESTED))
        ->withoutOverlapping(60);
}
