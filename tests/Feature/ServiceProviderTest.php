<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use Onelegdev\Icons\Facades\Icons as IconsFacade;
use Onelegdev\Icons\Icons;
use Onelegdev\Icons\IconsServiceProvider;
use Onelegdev\Icons\Sets\IconSet;
use Onelegdev\Icons\Targets\FluxTarget;
use Onelegdev\Icons\Targets\Target;

it('resolves the package root as a singleton', function () {
    expect(app(Icons::class))
        ->toBeInstanceOf(Icons::class)
        ->toBe(app(Icons::class));
});

it('resolves the facade to the package root', function () {
    expect(IconsFacade::getFacadeRoot())->toBe(app(Icons::class));
});

it('merges the package config', function () {
    expect(config('icons.set'))->toBe('hero')
        ->and(config('icons.target'))->toBe('flux')
        ->and(config('icons.path'))->toBe(resource_path('views/flux/icon'))
        ->and(config('icons.cache'))->toBe(storage_path('framework/icons'))
        ->and(config('icons.paths'))->toBe([resource_path('views'), app_path(), config_path()])
        ->and(array_keys(config('icons.sets')))->toBe(['hero', 'lucide', 'tabler', 'phosphor', 'bootstrap', 'remix', 'material'])
        ->and(config('icons.map'))->toBe([]);
});

it('lists the configured sets through the facade', function () {
    expect(IconsFacade::sets())
        ->toHaveKeys(['hero', 'lucide', 'tabler', 'phosphor', 'bootstrap', 'remix', 'material'])
        ->each->toBeInstanceOf(IconSet::class);
});

it('registers the commands', function () {
    expect(Artisan::all())->toHaveKeys(['icons:add', 'icons:migrate', 'icons:scan', 'icons:sets', 'icons:status']);
});

it('writes Flux icons into the configured path', function () {
    config(['icons.path' => '/app/resources/views/flux/icon/']);

    $target = app(Target::class);

    expect($target)->toBeInstanceOf(FluxTarget::class)
        ->and($target->directory())->toBe('/app/resources/views/flux/icon')
        ->and($target->path('bell'))->toBe('/app/resources/views/flux/icon/bell.blade.php')
        ->and($target->lockPath())->toBe('/app/resources/views/flux/icon/.icons.lock.json');
});

it('gives no file to a name that is not an icon name', function (string $name) {
    app(Target::class)->path($name);
})->with(['../../welcome', 'bell/../x', 'Bell', ''])->throws(InvalidArgumentException::class, 'is not an icon name');

it('refuses a target it does not have', function () {
    config(['icons.target' => 'svelte']);

    app(Target::class);
})->throws(InvalidArgumentException::class, '[icons.target] is [svelte], and the only target is [flux].');

it('keeps the values the application has configured', function () {
    config(['icons' => ['set' => 'lucide']]);

    (new IconsServiceProvider(app()))->register();

    expect(config('icons.set'))->toBe('lucide')
        ->and(config('icons.target'))->toBe('flux');
});

it('pins every configured set to a release', function () {
    foreach (config('icons.sets') as $name => $set) {
        expect($set['version'] ?? $set['ref'] ?? null)
            ->toMatch('/^\d+\.\d+\.\d+$/', "The [{$name}] set is not pinned to a release.");
    }
});

it('publishes the config file', function (string $tag) {
    // The mapping rather than the copy: the copy would land in the skeleton
    // every parallel test process loads its config from.
    $paths = ServiceProvider::pathsToPublish(IconsServiceProvider::class, $tag);

    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/icons.php')])
        ->and(array_values($paths))->toBe([config_path('icons.php')]);
})->with(['icons', 'icons-config']);

it('adds a section to php artisan about', function () {
    config(['icons.path' => $path = sys_get_temp_dir().'/icons-about-'.getmypid()]);
    File::ensureDirectoryExists($path);
    File::put($path.'/.icons.lock.json', json_encode(['bell' => ['set' => 'hero', 'version' => '2.2.0', 'digest' => 'x']]));

    try {
        Artisan::call('about', ['--only' => 'icons', '--json' => true]);
    } finally {
        File::deleteDirectory($path);
    }

    $section = json_decode(Artisan::output(), true)['icons'];

    expect($section)->toMatchArray([
        'set' => 'hero 2.2.0',
        'target' => 'flux',
        'path' => $path,
        'generated' => '1',
        'cache' => storage_path('framework/icons'),
    ])->and($section['sets'])->toContain('lucide 1.91.0');
});

it('reports a broken config in php artisan about rather than failing', function () {
    config(['icons.set' => 'nope', 'icons.target' => 'svelte']);

    expect(Artisan::call('about', ['--only' => 'icons', '--json' => true]))->toBe(0);

    $section = json_decode(Artisan::output(), true)['icons'];

    expect($section['set'])->toContain('[icons.set] is [nope]')
        ->and($section['target'])->toBe('svelte')
        ->and($section['path'])->toContain('the only target is [flux]');
});
