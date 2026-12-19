<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Fail loudly on mass-assignment of non-fillable attributes, lazy loading
        // (N+1) and access to missing attributes, outside production.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Admin-only actions use `can:admin` route middleware.
        Gate::define('admin', fn (User $user): bool => $user->is_admin === true);
    }
}
