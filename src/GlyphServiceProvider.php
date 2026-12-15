<?php

declare(strict_types=1);

namespace Onelegdev\Glyph;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Onelegdev\Glyph\Console\Commands\AddCommand;
use Onelegdev\Glyph\Console\Commands\MigrateCommand;
use Onelegdev\Glyph\Console\Commands\ScanCommand;
use Onelegdev\Glyph\Console\Commands\SetsCommand;
use Onelegdev\Glyph\Console\Commands\StatusCommand;
use Onelegdev\Glyph\Mapping\IconMap;
use Onelegdev\Glyph\Sets\IconSet;
use Onelegdev\Glyph\Sets\SetRepository;
use Onelegdev\Glyph\Targets\FluxTarget;
use Onelegdev\Glyph\Targets\Target;
use Throwable;

class GlyphServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/glyph.php', 'glyph');

        $this->app->singleton(SetRepository::class);
        $this->app->singleton(Glyph::class);

        // Built on every resolve, so `glyph.map` changed at run time is the map.
        $this->app->bind(IconMap::class, fn (Application $app): IconMap => $app->make(Glyph::class)->map());

        $this->app->bind(Target::class, function (Application $app): Target {
            $target = $app->make('config')->get('glyph.target');

            return match ($target) {
                'flux' => $app->make(FluxTarget::class),
                default => throw new InvalidArgumentException('[glyph.target] is ['.(is_string($target) ? $target : get_debug_type($target)).'], and the only target is [flux].'),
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
            __DIR__.'/../config/glyph.php' => config_path('glyph.php'),
        ], ['glyph', 'glyph-config']);

        $this->commands([
            AddCommand::class,
            MigrateCommand::class,
            ScanCommand::class,
            SetsCommand::class,
            StatusCommand::class,
        ]);

        AboutCommand::add('Glyph', fn (): array => $this->about());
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

        $target = $config->get('glyph.target');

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
