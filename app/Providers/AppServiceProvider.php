<?php

namespace App\Providers;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserIsActive;
use Carbon\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Carbon::setLocale('ar');

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Re-apply these on every Livewire action, not only on the first page load.
        Livewire::addPersistentMiddleware([
            EnsureUserIsActive::class,
            EnsurePasswordChanged::class,
        ]);
    }
}
