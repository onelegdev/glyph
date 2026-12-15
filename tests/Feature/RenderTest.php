<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\View\Component;

beforeEach(function () {
    $icons = $this->workspace().'/views/flux/icon';

    // Flux puts `resources/views/flux` ahead of its own stubs when it boots, if
    // the directory exists. This test's directory did not exist then, so it is
    // put ahead the same way, under the namespace Flux's components resolve in.
    View::prependNamespace(hash('xxh128', 'flux'), dirname($icons));
});

it('renders a Lucide icon in every variant Flux asks for', function (string $variant, string $size, string $stroke) {
    $this->artisan('glyph:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();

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
    $this->artisan('glyph:add', ['icons' => ['hero.x-mark'], '--from' => fixture('sets/hero')])->assertSuccessful();

    expect(Blade::render('<flux:icon.x-mark variant="'.$variant.'" />'))
        ->toContain("viewBox=\"{$viewBox}\"");
})->with([
    'outline' => ['outline', '0 0 24 24'],
    'mini' => ['mini', '0 0 20 20'],
    'micro' => ['micro', '0 0 16 16'],
]);

it('renders the outline for a variant Flux does not know, rather than throwing', function () {
    $this->artisan('glyph:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    expect(Blade::render('<flux:icon.bell variant="huge" />'))
        ->toContain('[:where(&amp;)]:size-6')
        ->toContain('stroke-width="2"');
});

it('is the icon a Flux component draws when it is given the name', function () {
    $this->artisan('glyph:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    expect(Blade::render('<flux:button icon="bell">Ring</flux:button>'))
        ->toContain('d="M10.268 21a2 2 0 0 0 3.464 0"');

    expect(Blade::render('<flux:icon name="bell" variant="micro" />'))
        ->toContain('d="M10.268 21a2 2 0 0 0 3.464 0"')
        ->toContain('stroke-width="2.5"');
});

it('passes classes and attributes through to the svg', function () {
    $this->artisan('glyph:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    expect(Blade::render('<flux:icon.bell class="size-12 text-red-500" data-test="ring" />'))
        ->toContain('size-12 text-red-500')
        ->toContain('data-test="ring"');
});

/**
 * Migrate a copy of a project to Lucide, and render from its icon directory.
 */
function migratedToLucide(string $workspace, string $project): string
{
    $copy = $workspace.'/'.basename($project);

    (new Filesystem)->copyDirectory($project, $copy);

    config(['glyph.path' => $copy.'/resources/views/flux/icon', 'glyph.set' => 'hero']);

    View::prependNamespace(hash('xxh128', 'flux'), $copy.'/resources/views/flux');

    return $copy;
}

it('draws the close button inside a Flux modal from the set the project migrated to', function () {
    $project = $this->workspace().'/project';

    (new Filesystem)->ensureDirectoryExists($project.'/resources/views');

    // Its small close button asks for `mini`: Heroicons' 20px solid `x-mark`.
    expect(Blade::render('<flux:modal name="edit">Edit</flux:modal>'))
        ->toContain('d="M6.28 5.22a.75.75 0 0 0-1.06 1.06');

    migratedToLucide($this->workspace(), $project);

    $this->artisan('glyph:migrate', ['--to' => 'lucide', '--path' => [$this->workspace().'/project/resources/views'], '--source' => fixture('sets/lucide-map'), '--allow-dirty' => true])
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    // What this process remembers from the render above: where it found
    // `x-mark`, before the migration wrote one, and the view `Blade::render()`
    // wrote for the string, which `view:clear` removed. A request after a
    // migration starts without either.
    View::flushFinderCache();
    Component::flushCache();

    // Flux's modal asks for `x-mark`, and gets Lucide's `x`, drawn heavier
    // for `mini`.
    expect(Blade::render('<flux:modal name="edit">Edit</flux:modal>'))
        ->toContain('d="M18 6 6 18"')
        ->toContain('stroke-width="2.25"')
        ->not->toContain('d="M6.28 5.22a.75.75 0 0 0-1.06 1.06');
});

it('renders every icon of the migrated starter kit in every variant Flux asks for', function () {
    $project = migratedToLucide($this->workspace(), fixture('projects/starter-kit'));

    $this->artisan('glyph:migrate', ['--to' => 'lucide', '--path' => [$project.'/resources/views'], '--source' => fixture('sets/lucide-map'), '--allow-dirty' => true])
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    $written = array_keys((array) json_decode((string) file_get_contents($project.'/resources/views/flux/icon/.glyph.lock.json'), true));

    expect($written)->toContain('x-mark', 'loading', 'house');

    foreach ($written as $name) {
        foreach (['outline', 'solid', 'mini', 'micro'] as $variant) {
            expect(Blade::render('<flux:icon :name="$name" :variant="$variant" />', ['name' => $name, 'variant' => $variant]))
                ->toContain('data-flux-icon')
                ->toContain('stroke="currentColor"');
        }
    }

    // Flux's spinner still spins, drawn by Lucide.
    expect(Blade::render('<flux:icon.loading />'))
        ->toContain('animate-spin')
        ->toContain('d="M21 12a9 9 0 1 1-6.219-8.56"');
});
