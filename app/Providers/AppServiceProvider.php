<?php

namespace App\Providers;

use App\Models\AdminUser;
use App\Services\Firebase\FirebaseDispatcher;
use App\Services\Rbac\PermissionResolver;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TaqnyatSmsSender;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmsSender::class, TaqnyatSmsSender::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        FirebaseDispatcher::registerModelEvents();

        if ($proxies = config('zahab.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        Gate::before(function ($user, string $ability) {
            if (! $user instanceof AdminUser) {
                return null;
            }

            if (app(PermissionResolver::class)->has($user, PermissionResolver::SUPER)) {
                return true;
            }

            return null;
        });
    }
}
