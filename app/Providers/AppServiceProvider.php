<?php

namespace App\Providers;

use App\Models\Role;
use App\Models\User;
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
        $isAdmin = fn (User $user): bool => $user->is_active && $user->role->name === Role::ADMIN;
        Gate::define('delete-records', $isAdmin);
        Gate::define('manage-users', $isAdmin);
    }
}
