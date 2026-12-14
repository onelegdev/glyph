<?php

declare(strict_types=1);

namespace Onelegdev\Icons;

use Illuminate\Support\ServiceProvider;
use Onelegdev\Icons\Console\Commands\IconsCommand;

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
        $this->loadRoutesFrom(__DIR__.'/../routes/icons.php');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'icons');

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'icons');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/icons.php' => config_path('icons.php'),
        ], ['icons', 'icons-config']);

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/icons'),
        ], ['icons', 'icons-views']);

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/icons'),
        ], ['icons', 'icons-lang']);

        $this->publishes([
            __DIR__.'/../public' => public_path('vendor/icons'),
        ], ['icons', 'icons-assets']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['icons', 'icons-migrations']);

        $this->commands([
            IconsCommand::class,
        ]);
    }
}
