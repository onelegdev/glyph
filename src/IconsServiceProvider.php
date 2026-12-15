<?php

declare(strict_types=1);

namespace Onelegdev\Icons;

use Illuminate\Support\ServiceProvider;

class IconsServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/icons.php', 'icons');

        $this->app->singleton(Icons::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/icons.php' => config_path('icons.php'),
        ], ['icons', 'icons-config']);
    }
}
