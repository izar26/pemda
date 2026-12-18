<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\ForceDeleteHandlerRegistry;
use App\Services\Admin\ForceDelete\Handlers\KonteksForceDeleteHandler;
use App\Services\Admin\ForceDelete\Handlers\MasterDataForceDeleteHandler;
use App\Services\Admin\ForceDelete\Handlers\OpdForceDeleteHandler;
use App\Services\Admin\ForceDelete\Handlers\PeriodeForceDeleteHandler;
use App\Services\Admin\ForceDelete\Handlers\RiskItemForceDeleteHandler;
use App\Services\Admin\ForceDelete\Handlers\RoleForceDeleteHandler;
use App\Services\Admin\ForceDelete\Handlers\SasaranIndikatorForceDeleteHandler;
use App\Services\Admin\ForceDelete\Handlers\TujuanForceDeleteHandler;
use App\Services\Admin\ForceDelete\Handlers\UserForceDeleteHandler;
use App\Services\Master\Contracts\MasterEntityRuleContract;
use App\Services\Master\MasterEntityPolicyResolver;
use App\Services\Master\Rules\DefaultMasterEntityRule;
use App\Services\Master\Rules\JenisFraudRule;
use App\Services\Master\Rules\OpdMasterRule;
use App\Services\Master\Rules\PenyebabRisikoRule;
use App\Services\Master\Rules\SubUnsurSpipRule;
use App\Services\Master\Rules\SumberDataRule;
use App\Services\Master\Rules\UnsurSpipRule;
use App\Services\Master\Rules\UrusanPemerintahanRule;
use App\Services\Perencanaan\Support\PeriodeWriteGuard;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->tag([
            PeriodeForceDeleteHandler::class,
            OpdForceDeleteHandler::class,
            TujuanForceDeleteHandler::class,
            SasaranIndikatorForceDeleteHandler::class,
            KonteksForceDeleteHandler::class,
            RiskItemForceDeleteHandler::class,
            MasterDataForceDeleteHandler::class,
            UserForceDeleteHandler::class,
            RoleForceDeleteHandler::class,
        ], ForceDeleteHandler::class);

        $this->app->singleton(ForceDeleteHandlerRegistry::class, function ($app) {
            return new ForceDeleteHandlerRegistry($app->tagged(ForceDeleteHandler::class));
        });

        $this->app->tag([
            DefaultMasterEntityRule::class,
            OpdMasterRule::class,
            UnsurSpipRule::class,
            SubUnsurSpipRule::class,
            JenisFraudRule::class,
            UrusanPemerintahanRule::class,
            SumberDataRule::class,
            PenyebabRisikoRule::class,
        ], MasterEntityRuleContract::class);

        $this->app->singleton(MasterEntityPolicyResolver::class, function ($app) {
            return new MasterEntityPolicyResolver(
                $app->tagged(MasterEntityRuleContract::class),
                $app->make(DefaultMasterEntityRule::class),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        foreach (['saving', 'deleting'] as $event) {
            Event::listen("eloquent.{$event}: App\\Models\\*", static function (string $event, array $payload) {
                PeriodeWriteGuard::checkModel($payload[0]);
            });
        }

        // Superadmin implicitly gets all permissions
        Gate::before(function ($user, $ability) {
            return $user->hasRole('Superadmin') ? true : null;
        });
    }
}
