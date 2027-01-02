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
use LogicException;
use Mollie\Api\Http\PendingRequest;
use Mollie\Api\MollieApiClient;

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
        $this->app->afterResolving(MollieApiClient::class, static function (MollieApiClient $client): void {
            $client->middleware()->onRequest(static function (PendingRequest $request): PendingRequest {
                if (config('features.migration_mode') && $request->method() !== 'GET') {
                    throw new LogicException('Migration mode only permits read-only Mollie requests.');
                }

                return $request;
            });
        });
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
