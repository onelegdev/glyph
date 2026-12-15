<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use Onelegdev\Glyph\Facades\Glyph as GlyphFacade;
use Onelegdev\Glyph\Glyph;
use Onelegdev\Glyph\GlyphServiceProvider;
use Onelegdev\Glyph\Sets\IconSet;
use Onelegdev\Glyph\Targets\FluxTarget;
use Onelegdev\Glyph\Targets\Target;

it('resolves the package root as a singleton', function () {
    expect(app(Glyph::class))
        ->toBeInstanceOf(Glyph::class)
        ->toBe(app(Glyph::class));
});

it('resolves the facade to the package root', function () {
    expect(GlyphFacade::getFacadeRoot())->toBe(app(Glyph::class));
});

it('merges the package config', function () {
    expect(config('glyph.set'))->toBe('hero')
        ->and(config('glyph.target'))->toBe('flux')
        ->and(config('glyph.path'))->toBe(resource_path('views/flux/icon'))
        ->and(config('glyph.cache'))->toBe(storage_path('framework/glyph'))
        ->and(config('glyph.paths'))->toBe([resource_path('views'), app_path(), config_path()])
        ->and(array_keys(config('glyph.sets')))->toBe(['hero', 'lucide', 'tabler', 'phosphor', 'bootstrap', 'remix', 'material'])
        ->and(config('glyph.map'))->toBe([]);
});

it('lists the configured sets through the facade', function () {
    expect(GlyphFacade::sets())
        ->toHaveKeys(['hero', 'lucide', 'tabler', 'phosphor', 'bootstrap', 'remix', 'material'])
        ->each->toBeInstanceOf(IconSet::class);
});

it('registers the commands', function () {
    expect(Artisan::all())->toHaveKeys(['glyph:add', 'glyph:migrate', 'glyph:scan', 'glyph:sets', 'glyph:status']);
});

it('writes Flux icons into the configured path', function () {
    config(['glyph.path' => '/app/resources/views/flux/icon/']);

    $target = app(Target::class);

    expect($target)->toBeInstanceOf(FluxTarget::class)
        ->and($target->directory())->toBe('/app/resources/views/flux/icon')
        ->and($target->path('bell'))->toBe('/app/resources/views/flux/icon/bell.blade.php')
        ->and($target->lockPath())->toBe('/app/resources/views/flux/icon/.glyph.lock.json');
});

it('gives no file to a name that is not an icon name', function (string $name) {
    app(Target::class)->path($name);
})->with(['../../welcome', 'bell/../x', 'Bell', ''])->throws(InvalidArgumentException::class, 'is not an icon name');

it('refuses a target it does not have', function () {
    config(['glyph.target' => 'svelte']);

    app(Target::class);
})->throws(InvalidArgumentException::class, '[glyph.target] is [svelte], and the only target is [flux].');

it('keeps the values the application has configured', function () {
    config(['glyph' => ['set' => 'lucide']]);

    (new GlyphServiceProvider(app()))->register();

    expect(config('glyph.set'))->toBe('lucide')
        ->and(config('glyph.target'))->toBe('flux');
});

it('pins every configured set to a release', function () {
    foreach (config('glyph.sets') as $name => $set) {
        expect($set['version'] ?? $set['ref'] ?? null)
            ->toMatch('/^\d+\.\d+\.\d+$/', "The [{$name}] set is not pinned to a release.");
    }
});

it('publishes the config file', function (string $tag) {
    // The mapping rather than the copy: the copy would land in the skeleton
    // every parallel test process loads its config from.
    $paths = ServiceProvider::pathsToPublish(GlyphServiceProvider::class, $tag);

    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/glyph.php')])
        ->and(array_values($paths))->toBe([config_path('glyph.php')]);
})->with(['glyph', 'glyph-config']);

it('adds a section to php artisan about', function () {
    config(['glyph.path' => $path = sys_get_temp_dir().'/icons-about-'.getmypid()]);
    File::ensureDirectoryExists($path);
    File::put($path.'/.glyph.lock.json', json_encode(['bell' => ['set' => 'hero', 'version' => '2.2.0', 'digest' => 'x']]));

    try {
        Artisan::call('about', ['--only' => 'glyph', '--json' => true]);
    } finally {
        File::deleteDirectory($path);
    }

    $section = json_decode(Artisan::output(), true)['glyph'];

    expect($section)->toMatchArray([
        'set' => 'hero 2.2.0',
        'target' => 'flux',
        'path' => $path,
        'generated' => '1',
        'cache' => storage_path('framework/glyph'),
    ])->and($section['sets'])->toContain('lucide 1.91.0');
});

it('reports a broken config in php artisan about rather than failing', function () {
    config(['glyph.set' => 'nope', 'glyph.target' => 'svelte']);

    expect(Artisan::call('about', ['--only' => 'glyph', '--json' => true]))->toBe(0);

    $section = json_decode(Artisan::output(), true)['glyph'];

    expect($section['set'])->toContain('[glyph.set] is [nope]')
        ->and($section['target'])->toBe('svelte')
        ->and($section['path'])->toContain('the only target is [flux]');
});
