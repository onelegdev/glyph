<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;

beforeEach(function () {
    $icons = $this->workspace().'/views/flux/icon';

    // Flux puts `resources/views/flux` ahead of its own stubs when it boots, if
    // the directory exists. This test's directory did not exist then, so it is
    // put ahead the same way, under the namespace Flux's components resolve in.
    View::prependNamespace(hash('xxh128', 'flux'), dirname($icons));
});

it('renders a Lucide icon in every variant Flux asks for', function (string $variant, string $size, string $stroke) {
    $this->artisan('icons:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    $html = Blade::render('<flux:icon.bell variant="'.$variant.'" />');

    // Lucide's bell, not the Heroicon Flux ships under the same name.
    expect($html)
        ->toContain('d="M10.268 21a2 2 0 0 0 3.464 0"')
        ->toContain("[:where(&amp;)]:{$size}")
        ->toContain("stroke-width=\"{$stroke}\"")
        ->toContain('data-flux-icon')
        ->toContain('aria-hidden="true"');
})->with([
    'outline' => ['outline', 'size-6', '2'],
    'solid' => ['solid', 'size-6', '2'],
    'mini' => ['mini', 'size-5', '2.25'],
    'micro' => ['micro', 'size-4', '2.5'],
]);

it('renders the drawing a set made for each variant', function (string $variant, string $viewBox) {
    $this->artisan('icons:add', ['icons' => ['hero.x-mark'], '--from' => fixture('sets/hero')])->assertSuccessful();

    expect(Blade::render('<flux:icon.x-mark variant="'.$variant.'" />'))
        ->toContain("viewBox=\"{$viewBox}\"");
})->with([
    'outline' => ['outline', '0 0 24 24'],
    'mini' => ['mini', '0 0 20 20'],
    'micro' => ['micro', '0 0 16 16'],
]);

it('renders the outline for a variant Flux does not know, rather than throwing', function () {
    $this->artisan('icons:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    expect(Blade::render('<flux:icon.bell variant="huge" />'))
        ->toContain('[:where(&amp;)]:size-6')
        ->toContain('stroke-width="2"');
});

it('is the icon a Flux component draws when it is given the name', function () {
    $this->artisan('icons:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    expect(Blade::render('<flux:button icon="bell">Ring</flux:button>'))
        ->toContain('d="M10.268 21a2 2 0 0 0 3.464 0"');

    expect(Blade::render('<flux:icon name="bell" variant="micro" />'))
        ->toContain('d="M10.268 21a2 2 0 0 0 3.464 0"')
        ->toContain('stroke-width="2.5"');
});

it('passes classes and attributes through to the svg', function () {
    $this->artisan('icons:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    expect(Blade::render('<flux:icon.bell class="size-12 text-red-500" data-test="ring" />'))
        ->toContain('size-12 text-red-500')
        ->toContain('data-test="ring"');
});
