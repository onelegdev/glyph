<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Onelegdev\Icons\Facades\Icons as IconsFacade;
use Onelegdev\Icons\Icons;
use Onelegdev\Icons\IconsServiceProvider;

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
        ->and(config('icons.paths'))->toBe([resource_path('views'), app_path()])
        ->and(config('icons.sets'))->toHaveKeys(['hero', 'lucide'])
        ->and(config('icons.map'))->toBe([]);
});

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
    $published = config_path('icons.php');

    File::delete($published);

    try {
        $this->artisan('vendor:publish', ['--tag' => $tag])->assertSuccessful();

        expect($published)->toBeFile()
            ->and(File::get($published))->toBe(File::get(__DIR__.'/../../config/icons.php'));
    } finally {
        File::delete($published);
    }
})->with(['icons', 'icons-config']);
