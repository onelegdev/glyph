<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Onelegdev\Icons\Lockfile;
use Onelegdev\Icons\Scanning\Classifier;
use Onelegdev\Icons\Scanning\Pattern;
use Onelegdev\Icons\Scanning\Reference;

beforeEach(function () {
    $this->icons = $this->workspace().'/views/flux/icon';

    (new Filesystem)->ensureDirectoryExists($this->icons);
});

/**
 * An icon file the application has, the way somebody other than this package
 * wrote it.
 */
function iconFile(string $name, string $contents): void
{
    file_put_contents(config('icons.path').'/'.$name.'.blade.php', $contents);
}

it('reads the set of an icon this package wrote from the lockfile', function () {
    // Flux draws a Heroicon `check`, but the application's own file is what
    // renders, and the lockfile says Lucide drew it.
    $this->artisan('icons:add', ['icons' => ['lucide.check'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    $classifier = app(Classifier::class);

    expect($classifier->classify('check'))->toBe('lucide')
        ->and($classifier->drawnBy('check'))->toBe('app');
});

it('reads the set an icon file credits', function () {
    // As the starter kit ships them, and as Flux's own stubs credit theirs.
    iconFile('layout-grid', "{{-- Credit: Lucide (https://lucide.dev) --}}\n\n<svg></svg>");
    iconFile('chevron-down', "@blaze(fold: true)\n\n{{-- Credit: Heroicons (https://heroicons.com) --}}\n\n<svg></svg>");
    iconFile('arrow', "{{-- Tabler Icons (https://tabler.io/icons), MIT licensed. --}}\n\n<svg></svg>");

    $classifier = app(Classifier::class);

    expect($classifier->classify('layout-grid'))->toBe('lucide')
        ->and($classifier->classify('chevron-down'))->toBe('hero')
        ->and($classifier->classify('arrow'))->toBe('tabler')
        ->and($classifier->drawnBy('layout-grid'))->toBe('app');
});

it('reads an icon file that credits nothing by its name', function () {
    iconFile('x-mark', '<svg></svg>');
    iconFile('acme-logo', '{{-- Drawn for Acme. --}} <svg></svg>');

    $classifier = app(Classifier::class);

    expect($classifier->classify('x-mark'))->toBe('hero')
        ->and($classifier->classify('acme-logo'))->toBe(Classifier::CUSTOM)
        ->and($classifier->drawnBy('acme-logo'))->toBe('app');
});

it('reads a name without a file as Flux draws it, and then by the manifests', function () {
    $classifier = app(Classifier::class);

    expect($classifier->classify('pencil'))->toBe('hero')
        ->and($classifier->drawnBy('pencil'))->toBe('flux')
        ->and($classifier->classify('loading'))->toBe('hero')
        // Nothing draws it, so it renders nothing.
        ->and($classifier->classify('house'))->toBe('lucide')
        ->and($classifier->drawnBy('house'))->toBe('missing')
        // A name Lucide has since dropped.
        ->and($classifier->classify('trash-2'))->toBe('lucide')
        ->and($classifier->classify('acme-logo'))->toBe(Classifier::CUSTOM)
        ->and($classifier->drawnBy('acme-logo'))->toBe('missing');
});

it('looks a name up in the application set first', function () {
    // Lucide, Tabler, Phosphor and Bootstrap all draw an `x`.
    expect(app(Classifier::class)->classify('x'))->toBe('lucide');

    config(['icons.set' => 'tabler']);

    expect(app(Classifier::class)->classify('x'))->toBe('tabler');
});

it('ignores what the lockfile says about an icon whose file is gone', function () {
    $lock = Lockfile::read(new Filesystem, $this->icons.'/.icons.lock.json');
    $lock->put('bell', 'lucide', '1.91.0', str_repeat('0', 64));
    $lock->save();

    expect(app(Classifier::class)->classify('bell'))->toBe('hero');
});

it('reads no file for a name that is not one', function () {
    file_put_contents($this->workspace().'/views/flux/escape.blade.php', '{{-- Credit: Lucide (https://lucide.dev) --}}');

    $classifier = app(Classifier::class);

    expect($classifier->classify('../escape'))->toBe(Classifier::CUSTOM)
        ->and($classifier->drawnBy('../escape'))->toBe('missing');
});

it('gives each reference the set of its name', function () {
    $references = app(Classifier::class)->classifyAll([
        new Reference('a.blade.php', 0, 1, Pattern::Component, 'x-mark'),
        new Reference('a.blade.php', 20, 1, Pattern::Expression, null, null, '$icon'),
    ]);

    expect($references[0]->set)->toBe('hero')
        ->and($references[0]->name)->toBe('x-mark')
        ->and($references[1]->set)->toBeNull();
});

it('reads the name a set draws an icon by, where this package wrote it under another', function () {
    // Lucide's `x`, written as the `x-mark` Flux asks for.
    $this->artisan('icons:add', ['icons' => ['lucide.x'], '--from' => fixture('sets/lucide')])->assertSuccessful();
    rename($this->icons.'/x.blade.php', $this->icons.'/x-mark.blade.php');

    $lock = Lockfile::read(new Filesystem, $this->icons.'/.icons.lock.json');
    $lock->put('x-mark', 'lucide', null, (string) $lock->get('x')['digest'], 'x');
    $lock->forget('x');
    $lock->save();

    iconFile('acme-logo', '<svg></svg>');

    $classifier = app(Classifier::class);

    expect($classifier->drawing('x-mark'))->toBe('x')
        ->and($classifier->credited('x-mark'))->toBe('lucide')
        ->and($classifier->written('x-mark'))->toBeTrue()
        ->and($classifier->drawing('acme-logo'))->toBe('acme-logo')
        ->and($classifier->credited('acme-logo'))->toBeNull()
        ->and($classifier->written('acme-logo'))->toBeFalse()
        ->and($classifier->credited('bell'))->toBeNull();
});
