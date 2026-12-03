<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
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
        // Produksi selalu lewat HTTPS agar cookie sesi bertanda Secure dan
        // aset tidak memicu mixed content di Hostinger.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
