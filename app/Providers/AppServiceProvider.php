<?php

namespace App\Providers;

use App\Models\AdminUser;
use App\Services\Rbac\PermissionResolver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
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
