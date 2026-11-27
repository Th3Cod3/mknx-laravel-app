<?php

namespace App\Providers;

use App\Models\Auth\Passkey;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        Passkeys::usePasskeyModel(Passkey::class);
    }

    /** Bootstrap any application services. */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /** Configure default behaviors for production-ready applications. */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);
        Model::automaticallyEagerLoadRelationships();
        Model::shouldBeStrict();

        if ($this->app->isProduction()) {
            DB::prohibitDestructiveCommands();

            Password::defaults(
                static fn () => Password::min(12)
                    ->letters()
                    ->mixedCase()
                    ->numbers()
                    ->symbols()
                    ->max(255)
                    ->uncompromised()
            );
        }
    }
}
