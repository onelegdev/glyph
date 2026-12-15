<?php

declare(strict_types=1);

namespace Onelegdev\Icons;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Onelegdev\Icons\Console\Commands\AddCommand;
use Onelegdev\Icons\Console\Commands\MigrateCommand;
use Onelegdev\Icons\Console\Commands\ScanCommand;
use Onelegdev\Icons\Console\Commands\SetsCommand;
use Onelegdev\Icons\Console\Commands\StatusCommand;
use Onelegdev\Icons\Mapping\IconMap;
use Onelegdev\Icons\Sets\SetRepository;
use Onelegdev\Icons\Targets\FluxTarget;
use Onelegdev\Icons\Targets\Target;

class IconsServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/icons.php', 'icons');

        $this->app->singleton(SetRepository::class);
        $this->app->singleton(Icons::class);

        // Built on every resolve, so `icons.map` changed at run time is the map.
        $this->app->bind(IconMap::class, fn (Application $app): IconMap => $app->make(Icons::class)->map());

        $this->app->bind(Target::class, function (Application $app): Target {
            $target = $app->make('config')->get('icons.target');

            return match ($target) {
                'flux' => $app->make(FluxTarget::class),
                default => throw new InvalidArgumentException('[icons.target] is ['.(is_string($target) ? $target : get_debug_type($target)).'], and the only target is [flux].'),
            };
        });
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

        $this->commands([
            AddCommand::class,
            MigrateCommand::class,
            ScanCommand::class,
            SetsCommand::class,
            StatusCommand::class,
        ]);
    }
}
