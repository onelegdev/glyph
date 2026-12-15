<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Onelegdev\Glyph\Scanning\FluxInternals;

/**
 * What `glyph:scan --json` reports for a project, with the project's path
 * taken out so the report reads the same on every machine.
 *
 * @param  array<string, mixed>  $options
 */
function scanReport(string $project, array $options = []): string
{
    Artisan::call('glyph:scan', ['--path' => [$project.'/resources/views'], '--json' => true, ...$options]);

    return str_replace(str_replace('\\', '/', $project).'/', '', trim(Artisan::output()));
}

/**
 * The same report, decoded.
 *
 * @return array<string, mixed>
 */
function scanned_json(string $project): array
{
    return (array) json_decode(scanReport($project), true);
}

/**
 * One icon's row in a decoded report.
 *
 * @param  array<string, mixed>  $report
 * @return array<string, mixed>|null
 */
function iconRow(array $report, string $section, string $name): ?array
{
    foreach ((array) $report[$section] as $row) {
        if (is_array($row) && ($row['name'] ?? null) === $name) {
            return $row;
        }
    }

    return null;
}

/**
 * An empty project of this test's own, and its views.
 */
function emptyProject(string $workspace): string
{
    (new Filesystem)->ensureDirectoryExists($workspace.'/project/resources/views');

    return $workspace.'/project';
}

/**
 * A starter kit, with its own icon directory and the application set it
 * ships with.
 */
function kit(string $kit): string
{
    $project = fixture("projects/{$kit}");

    config(['glyph.path' => $project.'/resources/views/flux/icon', 'glyph.set' => 'hero']);

    return $project;
}

it('reports what the starter kit draws', function (string $kit) {
    expect(scanReport(kit($kit)))->toMatchSnapshot();
})->with(['starter-kit', 'starter-kit-teams']);

it('reads the starter kit the way it is drawn', function () {
    $report = scanned_json(kit('starter-kit'));

    // A Heroicon Flux draws, used three ways in the kit.
    expect(iconRow($report, 'icons', 'chevron-down'))->toMatchArray([
        'set' => 'hero',
        'concept' => 'chevron-down',
        'drawn_by' => 'flux',
        'uses' => 2,
        'files' => 2,
    ])->and(array_column((array) iconRow($report, 'icons', 'chevron-down')['references'], 'pattern'))->toBe(['component', 'attribute']);

    // One of the four Lucide icons the kit ships, read by the credit it
    // ships with.
    expect(iconRow($report, 'icons', 'layout-grid'))->toMatchArray([
        'set' => 'lucide',
        'concept' => 'grid',
        'drawn_by' => 'app',
    ]);

    // `icon:variant="outline"` is not an icon called `outline`.
    expect(iconRow($report, 'icons', 'outline'))->toBeNull()
        ->and($report['dynamic'])->toBe([]);
});

it('reports an icon an expression chooses, for a person to check', function () {
    $report = scanned_json(kit('starter-kit-teams'));

    expect($report['dynamic'])->toBe([[
        'file' => 'resources/views/pages/teams/index.blade.php',
        'line' => 122,
        'pattern' => 'expression',
        'expression' => "\$team->role === 'member' ? 'eye' : 'pencil'",
        'names' => ['eye', 'pencil'],
    ]]);

    // No row in the map covers `pencil`, which only the expression names.
    expect(iconRow($report, 'icons', 'pencil'))->toMatchArray([
        'set' => 'hero',
        'concept' => null,
        'uses' => 1,
        'dynamic' => 1,
    ]);
});

it('prints the report as tables', function () {
    $project = kit('starter-kit-teams');

    $this->artisan('glyph:scan', ['--path' => [$project.'/resources/views']])
        ->expectsOutputToContain('Icons ([glyph.set] is hero)')
        ->expectsTable(
            ['Icon', 'Set', 'Uses', 'Files', 'Concept', 'Drawn by'],
            [
                ['arrow-path', 'hero', '1', '1', 'refresh', 'flux'],
                ['arrow-right-start-on-rectangle', 'hero', '3', '3', 'log-out', 'flux'],
                ['bars-2', 'hero', '2', '2', 'menu', 'flux'],
                ['book-open-text', 'lucide', '3', '2', 'book', 'app'],
                ['check', 'hero', '2', '2', 'check', 'flux'],
                ['chevron-down', 'hero', '3', '3', 'chevron-down', 'flux'],
                ['chevron-right', 'hero', '1', '1', 'chevron-right', 'flux'],
                ['chevrons-up-down', 'lucide', '2', '2', 'chevron-up-down', 'app'],
                ['cog', 'hero', '2', '2', 'settings', 'flux'],
                ['computer-desktop', 'hero', '1', '1', 'computer', 'flux'],
                ['document-duplicate', 'hero', '1', '1', 'copy', 'flux'],
                ['envelope', 'hero', '1', '1', 'mail', 'flux'],
                ['eye', 'hero', '2 (1 dynamic)', '2', 'eye', 'flux'],
                ['eye-slash', 'hero', '1', '1', 'eye-off', 'flux'],
                ['finger-print', 'hero', '1', '1', 'fingerprint', 'flux'],
                ['folder-git-2', 'lucide', '3', '2', 'folder', 'app'],
                ['home', 'hero', '1', '1', 'home', 'flux'],
                ['information-circle', 'hero', '1', '1', 'info', 'flux'],
                ['key', 'hero', '2', '1', 'key', 'flux'],
                ['layout-grid', 'lucide', '2', '1', 'grid', 'app'],
                ['loading', 'hero', '2', '1', 'loading', 'flux'],
                ['lock-closed', 'hero', '1', '1', 'lock', 'flux'],
                ['magnifying-glass', 'hero', '1', '1', 'search', 'flux'],
                ['moon', 'hero', '1', '1', 'moon', 'flux'],
                ['pencil', 'hero', '1 (1 dynamic)', '1', '-', 'flux'],
                ['plus', 'hero', '3', '3', 'plus', 'flux'],
                ['qr-code', 'hero', '1', '1', 'qr-code', 'flux'],
                ['sun', 'hero', '1', '1', 'sun', 'flux'],
                ['trash', 'hero', '1', '1', 'trash', 'flux'],
                ['user-plus', 'hero', '1', '1', 'user-plus', 'flux'],
                ['users', 'hero', '1', '1', 'users', 'flux'],
                ['x-circle', 'hero', '2', '2', 'circle-x', 'flux'],
                ['x-mark', 'hero', '2', '1', 'close', 'flux'],
            ],
        )
        ->expectsOutputToContain('Dynamic references')
        ->expectsOutputToContain('Drawn by name inside Flux')
        ->expectsOutputToContain('Drawn inline by Flux')
        ->doesntExpectOutputToContain('render nothing')
        ->assertSuccessful();
});

it('warns about an icon nothing draws', function () {
    $project = emptyProject($this->workspace());

    file_put_contents($project.'/resources/views/nav.blade.php', '<flux:navlist.item icon="house" /> <flux:icon.home />');

    $this->artisan('glyph:scan', ['--path' => [$project.'/resources/views']])
        ->expectsOutputToContain('1 icon(s) have no file and are not drawn by Flux, so they render nothing: house.')
        ->assertSuccessful();
});

it('fails on an icon nothing draws when asked to', function (bool $json) {
    $project = emptyProject($this->workspace());

    file_put_contents($project.'/resources/views/nav.blade.php', '<flux:navlist.item icon="house" />');

    $this->artisan('glyph:scan', ['--path' => [$project.'/resources/views'], '--json' => $json, '--fail-on-missing' => true])
        ->assertFailed();
})->with(['table' => false, 'json' => true]);

it('passes with --fail-on-missing when every icon is drawn', function () {
    $project = emptyProject($this->workspace());

    file_put_contents($project.'/resources/views/nav.blade.php', '<flux:icon.home />');

    $this->artisan('glyph:scan', ['--path' => [$project.'/resources/views'], '--json' => true, '--fail-on-missing' => true])
        ->assertSuccessful();
});

it('reports what Flux draws inside its components, and what this application draws in its place', function () {
    $project = emptyProject($this->workspace());

    // `x-mark`, which Flux's modal asks for, drawn from Lucide.
    $this->artisan('glyph:add', ['icons' => ['lucide.x'], '--from' => fixture('sets/lucide')])->assertSuccessful();
    rename(config('glyph.path').'/x.blade.php', config('glyph.path').'/x-mark.blade.php');
    file_put_contents(config('glyph.path').'/.glyph.lock.json', str_replace('"x":', '"x-mark":', (string) file_get_contents(config('glyph.path').'/.glyph.lock.json')));

    $report = scanned_json($project);

    expect(iconRow($report, 'flux', 'x-mark'))->toBe([
        'name' => 'x-mark',
        'concept' => 'close',
        'used_by' => ['flux'],
        'set' => 'lucide',
        'drawn_by' => 'app',
    ])->and(iconRow($report, 'flux', 'chevron-down'))->toMatchArray(['set' => 'hero', 'drawn_by' => 'flux'])
        // Only what Flux, rather than Flux Pro, draws.
        ->and(iconRow($report, 'flux', 'calendar'))->toBeNull()
        ->and(array_column((array) $report['inline'], 'component'))->toBe(['toast', 'sidebar.collapse'])
        // An icon file nothing uses is still one the application has.
        ->and(iconRow($report, 'icons', 'x-mark'))->toMatchArray(['set' => 'lucide', 'uses' => 0, 'drawn_by' => 'app']);
});

it('reports what Flux Pro draws when the application has it', function () {
    app()->instance(FluxInternals::class, new FluxInternals(packages: ['flux', 'flux-pro']));

    $report = scanned_json(emptyProject($this->workspace()));

    expect(iconRow($report, 'flux', 'calendar'))->toMatchArray(['used_by' => ['flux-pro']])
        ->and(iconRow($report, 'flux', 'x-mark'))->toMatchArray(['used_by' => ['flux', 'flux-pro']])
        ->and(array_column((array) $report['inline'], 'component'))->toBe(['toast', 'sidebar.collapse', 'editor', 'calendar', 'date-picker']);
});

it('scans glyph.paths when given no path', function () {
    $views = emptyProject($this->workspace()).'/resources/views';

    file_put_contents($views.'/nav.blade.php', '<flux:icon.home />');

    config(['glyph.paths' => [$views, $this->workspace().'/nothing-here']]);

    Artisan::call('glyph:scan', ['--json' => true]);

    $report = (array) json_decode(Artisan::output(), true);

    expect(array_column((array) $report['icons'], 'name'))->toBe(['home']);
});

it('fails on a path that is not there', function () {
    $this->artisan('glyph:scan', ['--path' => ['resources/nothing-here']])
        ->expectsOutputToContain('[resources/nothing-here] is not a file or directory to scan.')
        ->assertFailed();
});

it('says so when it finds no icons', function () {
    $this->artisan('glyph:scan', ['--path' => [emptyProject($this->workspace())]])
        ->expectsOutputToContain('No icons found.')
        ->assertSuccessful();
});
