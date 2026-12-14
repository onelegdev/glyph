<?php

declare(strict_types=1);

use Onelegdev\Icons\Icons;

it('resolves the singleton', function () {
    expect(app(Icons::class))->toBeInstanceOf(Icons::class);
});

it('returns the same instance from the container', function () {
    expect(app(Icons::class))->toBe(app(Icons::class));
});

it('merges the package config', function () {
    expect(config('icons.placeholder'))->toBe('default');
});

it('loads the package translations', function () {
    expect(trans('icons::messages.placeholder'))->toBe('Icons placeholder translation.');
});

it('loads the package views', function () {
    expect(view()->exists('icons::placeholder'))->toBeTrue();
});

it('registers the artisan command', function () {
    $this->artisan('icons:placeholder')
        ->expectsOutputToContain('Icons placeholder command executed.')
        ->assertSuccessful();
});
