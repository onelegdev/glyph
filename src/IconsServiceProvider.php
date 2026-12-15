<?php

declare(strict_types=1);

namespace Onelegdev\Icons;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Onelegdev\Icons\Console\Commands\AddCommand;
use Onelegdev\Icons\Console\Commands\MigrateCommand;
use Onelegdev\Icons\Console\Commands\ScanCommand;
use Onelegdev\Icons\Console\Commands\SetsCommand;
use Onelegdev\Icons\Console\Commands\StatusCommand;
use Onelegdev\Icons\Mapping\IconMap;
use Onelegdev\Icons\Sets\IconSet;
use Onelegdev\Icons\Sets\SetRepository;
use Onelegdev\Icons\Targets\FluxTarget;
use Onelegdev\Icons\Targets\Target;
use Throwable;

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

        AboutCommand::add('Icons', fn (): array => $this->about());
    }

    /**
     * The section `php artisan about` shows. It reports a broken config rather
     * than throwing, since `about` is where someone goes to find out why.
     *
     * @return array<string, string>
     */
    private function about(): array
    {
        $config = $this->app->make('config');
        $sets = $this->app->make(SetRepository::class);

        $pin = static fn (IconSet $set): string => $set->version === null
            ? $set->name
            : $set->name.' '.$set->version.($set->commit === null ? '' : ' ('.substr($set->commit, 0, 7).')');

        try {
            $set = $pin($sets->get($sets->default()));
        } catch (Throwable $e) {
            $set = '<fg=red>'.$e->getMessage().'</>';
        }

        try {
            $destination = $this->app->make(Target::class);
            $path = $destination->directory();
            $generated = (string) count(Lockfile::read($this->app->make(Filesystem::class), $destination->lockPath())->all());
        } catch (Throwable $e) {
            $path = $generated = '<fg=red>'.$e->getMessage().'</>';
        }

        try {
            $pinned = implode(', ', array_map($pin, $sets->all()));
        } catch (Throwable $e) {
            $pinned = '<fg=red>'.$e->getMessage().'</>';
        }

        $target = $config->get('icons.target');

        return [
            'Set' => $set,
            'Target' => is_string($target) ? $target : get_debug_type($target),
            'Path' => $path,
            'Generated' => $generated,
            'Cache' => $sets->cache(),
            'Sets' => $pinned,
        ];
    }
}
