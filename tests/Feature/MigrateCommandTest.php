<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Onelegdev\Glyph\Facades\Glyph;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Process\Process;

/**
 * A copy of a starter kit of this test's own to migrate, whose icon directory
 * is the application's.
 */
function copiedKit(string $kit, string $workspace): string
{
    $project = $workspace.'/'.$kit;

    (new Filesystem)->copyDirectory(fixture("projects/{$kit}"), $project);

    config(['glyph.path' => $project.'/resources/views/flux/icon', 'glyph.set' => 'hero']);

    return $project;
}

/**
 * A project of this test's own with these views, whose icon directory is the
 * application's.
 *
 * @param  array<string, string>  $views
 */
function viewsProject(string $workspace, array $views): string
{
    $project = $workspace.'/project';
    $files = new Filesystem;

    $files->ensureDirectoryExists($project.'/resources/views/flux/icon');

    foreach ($views as $path => $contents) {
        $files->ensureDirectoryExists(dirname($project.'/resources/views/'.$path));
        $files->put($project.'/resources/views/'.$path, $contents);
    }

    config(['glyph.path' => $project.'/resources/views/flux/icon', 'glyph.set' => 'hero']);

    return $project;
}

/**
 * The options that migrate a project's views to Lucide, read from the fixture
 * that draws every Lucide icon the map names, outside git.
 *
 * @param  array<string, mixed>  $options
 * @return array<string, mixed>
 */
function toLucide(string $project, array $options = []): array
{
    return [
        '--to' => 'lucide',
        '--path' => [$project.'/resources/views'],
        '--source' => fixture('sets/lucide-map'),
        '--allow-dirty' => true,
        ...$options,
    ];
}

/**
 * A directory with a drawing of every Bootstrap icon the map names, and of
 * these, to migrate to Bootstrap from without fetching it.
 *
 * @param  list<string>  $also
 */
function bootstrapDrawings(string $workspace, array $also = []): string
{
    $directory = $workspace.'/bootstrap';
    $files = new Filesystem;

    $files->ensureDirectoryExists($directory);

    foreach ([...array_map(fn ($concept): ?string => $concept->name('bootstrap'), Glyph::map()->concepts()), ...$also] as $name) {
        if ($name !== null) {
            $files->put("{$directory}/{$name}.svg", '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor"><path d="M1 1h14v14H1z"/></svg>');
        }
    }

    return $directory;
}

/**
 * What a migration changed in a project: every line it rewrote, then every
 * icon file and what the lockfile says it draws.
 */
function migrationDiff(string $original, string $project): string
{
    $views = [];

    foreach ((new Filesystem)->allFiles($original.'/resources/views') as $file) {
        $views[] = str_replace('\\', '/', $file->getRelativePathname());
    }

    sort($views, SORT_STRING);

    $out = [];

    foreach ($views as $view) {
        if (str_starts_with($view, 'flux/icon/')) {
            continue;
        }

        // A name is rewritten in place, so a line is still the same line.
        $before = explode("\n", (string) file_get_contents($original.'/resources/views/'.$view));
        $after = explode("\n", (string) file_get_contents($project.'/resources/views/'.$view));

        foreach ($before as $i => $line) {
            if ($line !== ($after[$i] ?? null)) {
                $out[] = $view.':'.($i + 1);
                $out[] = '- '.trim($line);
                $out[] = '+ '.trim($after[$i] ?? '');
            }
        }
    }

    $out[] = '';

    $icons = $project.'/resources/views/flux/icon';
    $lock = lockOf($icons);

    $names = array_map(fn (string $path): string => basename($path, '.blade.php'), glob($icons.'/*.blade.php') ?: []);

    sort($names, SORT_STRING);

    foreach ($names as $name) {
        $entry = $lock[$name] ?? null;

        $out[] = is_array($entry)
            ? "{$name}: {$entry['set']} ".($entry['name'] ?? $name)
            : "{$name}: not written by this package";
    }

    return implode("\n", $out)."\n";
}

/**
 * The lockfile in an icon directory, decoded, or nothing where there is none.
 *
 * @return array<string, mixed>
 */
function lockOf(string $icons): array
{
    $path = $icons.'/.glyph.lock.json';

    return is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
}

/**
 * What `glyph:scan --json` reports for a project's views, decoded.
 *
 * @return array<string, mixed>
 */
function scanOf(string $project): array
{
    Artisan::call('glyph:scan', ['--path' => [$project.'/resources/views'], '--json' => true]);

    return (array) json_decode(Artisan::output(), true);
}

/**
 * Run git in a directory, as somebody who commits without signing.
 */
function git(string $directory, string ...$arguments): string
{
    $process = new Process(['git', '-c', 'user.name=Icons', '-c', 'user.email=icons@example.com', '-c', 'commit.gpgsign=false', ...$arguments], $directory);
    $process->mustRun();

    return $process->getOutput();
}

function view_of(string $project, string $view): string
{
    return (string) file_get_contents($project.'/resources/views/'.$view);
}

$kits = [
    'starter-kit' => ['starter-kit', []],
    // The teams kit picks `pencil` in an expression, which the map does not
    // know and Lucide draws by the same name.
    'starter-kit-teams' => ['starter-kit-teams', ['--accept-guesses' => true]],
];

it('migrates the starter kit to Lucide', function (string $kit, array $options) {
    $project = copiedKit($kit, $this->workspace());

    $this->artisan('glyph:migrate', toLucide($project, $options))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->expectsOutputToContain('Migrated to [lucide].')
        ->assertSuccessful();

    expect(migrationDiff(fixture("projects/{$kit}"), $project))->toMatchSnapshot();
})->with($kits);

it('leaves nothing in the migrated kit drawn from Heroicons, but what Flux draws inline', function (string $kit, array $options) {
    $project = copiedKit($kit, $this->workspace());

    $this->artisan('glyph:migrate', toLucide($project, $options))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    $report = scanOf($project);

    expect(array_values(array_unique(array_column((array) $report['icons'], 'set'))))->toBe(['lucide'])
        ->and(array_values(array_unique(array_column((array) $report['icons'], 'drawn_by'))))->toBe(['app'])
        ->and(array_values(array_unique(array_column((array) $report['flux'], 'set'))))->toBe(['lucide'])
        ->and(array_values(array_unique(array_column((array) $report['flux'], 'drawn_by'))))->toBe(['app'])
        ->and(array_column((array) $report['inline'], 'component'))->toBe(['toast', 'sidebar.collapse']);

    // Flux's `x-mark` is Lucide's `x`, which the map still knows as `close`.
    expect(array_column((array) $report['icons'], 'concept', 'name'))->toMatchArray(['x-mark' => 'close']);

    $this->artisan('glyph:migrate', toLucide($project, $options))
        ->expectsOutputToContain('Nothing to migrate')
        ->assertSuccessful();
})->with($kits);

it('shows the plan, and changes nothing on a dry run', function () {
    $project = copiedKit('starter-kit', $this->workspace());

    $this->artisan('glyph:migrate', toLucide($project, ['--dry-run' => true]))
        ->expectsOutputToContain('Moving to [lucide]')
        ->expectsTable(['Icon', 'Used by', 'Set', 'Lucide'], [
            ['check', 'flux', 'hero', 'check'],
            ['chevron-down', 'flux', 'hero', 'chevron-down'],
            ['chevron-left', 'flux', 'hero', 'chevron-left'],
            ['chevron-right', 'flux', 'hero', 'chevron-right'],
            ['chevron-up', 'flux', 'hero', 'chevron-up'],
            ['clipboard-document', 'flux', 'hero', 'clipboard'],
            ['clipboard-document-check', 'flux', 'hero', 'clipboard-check'],
            ['exclamation-triangle', 'flux', 'hero', 'triangle-exclamation-point'],
            ['eye', 'flux', 'hero', 'eye'],
            ['eye-slash', 'flux', 'hero', 'eye-off'],
            ['globe-alt', 'flux', 'hero', 'globe'],
            ['loading', 'flux', 'hero', 'loader-circle'],
            ['magnifying-glass', 'flux', 'hero', 'search'],
            ['minus', 'flux', 'hero', 'minus'],
            ['slash', 'flux', 'hero', 'slash'],
            ['user', 'flux', 'hero', 'user'],
            ['x-mark', 'flux', 'hero', 'x'],
        ])
        ->expectsOutputToContain('Drawn inline by Flux, which no icon file reaches')
        ->expectsOutputToContain('Dry run: nothing was changed.')
        ->assertSuccessful();

    expect(migrationDiff(fixture('projects/starter-kit'), $project))->toBe(implode("\n", [
        '',
        'book-open-text: not written by this package',
        'chevrons-up-down: not written by this package',
        'folder-git-2: not written by this package',
        'layout-grid: not written by this package',
        '',
    ]));
});

it('leaves Flux its own icon where the target set draws nothing for it', function () {
    $project = copiedKit('starter-kit', $this->workspace());

    $this->artisan('glyph:migrate', ['--to' => 'phosphor', '--path' => [$project.'/resources/views'], '--dry-run' => true, '--allow-dirty' => true])
        ->expectsTable(['Icon', 'Used by', 'Set', 'Phosphor'], [
            ['check', 'flux', 'hero', 'check'],
            ['chevron-down', 'flux', 'hero', 'caret-down'],
            ['chevron-left', 'flux', 'hero', 'caret-left'],
            ['chevron-right', 'flux', 'hero', 'caret-right'],
            ['chevron-up', 'flux', 'hero', 'caret-up'],
            ['clipboard-document', 'flux', 'hero', 'clipboard'],
            ['clipboard-document-check', 'flux', 'hero', '- (none, stays hero)'],
            ['exclamation-triangle', 'flux', 'hero', 'warning'],
            ['eye', 'flux', 'hero', 'eye'],
            ['eye-slash', 'flux', 'hero', 'eye-slash'],
            ['globe-alt', 'flux', 'hero', 'globe'],
            ['loading', 'flux', 'hero', 'circle-notch'],
            ['magnifying-glass', 'flux', 'hero', 'magnifying-glass'],
            ['minus', 'flux', 'hero', 'minus'],
            ['slash', 'flux', 'hero', '- (none, stays hero)'],
            ['user', 'flux', 'hero', 'user'],
            ['x-mark', 'flux', 'hero', 'x'],
        ])
        ->expectsOutputToContain('Dry run: nothing was changed.')
        ->assertSuccessful();
});

it('removes the icon of the set it leaves where the target set has nothing for Flux', function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home />']);
    $icons = config('glyph.path');

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    expect(lockOf($icons)['loading'])->toMatchArray(['set' => 'lucide', 'name' => 'loader-circle']);

    $bootstrap = bootstrapDrawings($this->workspace());

    // Bootstrap draws no spinner, so Flux draws its own once Lucide's is gone.
    $this->artisan('glyph:migrate', ['--to' => 'bootstrap', '--path' => [$project.'/resources/views'], '--source' => $bootstrap, '--allow-dirty' => true])
        ->expectsTable(['Icon', 'Used by', 'Set', 'Bootstrap'], [
            ['check', 'flux', 'lucide', 'check-lg'],
            ['chevron-down', 'flux', 'lucide', 'chevron-down'],
            ['chevron-left', 'flux', 'lucide', 'chevron-left'],
            ['chevron-right', 'flux', 'lucide', 'chevron-right'],
            ['chevron-up', 'flux', 'lucide', 'chevron-up'],
            ['clipboard-document', 'flux', 'lucide', 'clipboard'],
            ['clipboard-document-check', 'flux', 'lucide', 'clipboard-check'],
            ['exclamation-triangle', 'flux', 'lucide', 'exclamation-triangle'],
            ['eye', 'flux', 'lucide', 'eye'],
            ['eye-slash', 'flux', 'lucide', 'eye-slash'],
            ['globe-alt', 'flux', 'lucide', 'globe'],
            ['loading', 'flux', 'lucide', '- (none, Flux draws its own)'],
            ['magnifying-glass', 'flux', 'lucide', 'search'],
            ['minus', 'flux', 'lucide', 'dash-lg'],
            ['slash', 'flux', 'lucide', 'slash-lg'],
            ['user', 'flux', 'lucide', 'person'],
            ['x-mark', 'flux', 'lucide', 'x-lg'],
        ])
        ->expectsConfirmation('Migrate the project to [bootstrap]?', 'yes')
        ->assertSuccessful();

    expect(file_exists($icons.'/loading.blade.php'))->toBeFalse()
        ->and(lockOf($icons))->not->toHaveKey('loading')
        ->and(lockOf($icons)['x-mark'])->toMatchArray(['set' => 'bootstrap', 'name' => 'x-lg'])
        ->and(view_of($project, 'nav.blade.php'))->toBe('<flux:icon.house />')
        ->and(lockOf($icons)['house']['set'])->toBe('bootstrap');
});

it("rewrites the project's names to the Heroicons Flux draws where the target set has nothing for them", function () {
    $project = copiedKit('starter-kit', $this->workspace());
    $icons = config('glyph.path');

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    expect(view_of($project, 'pages/settings/two-factor-setup-modal.blade.php'))->toContain('<flux:icon.loader-circle/>');

    $this->artisan('glyph:migrate', ['--to' => 'bootstrap', '--path' => [$project.'/resources/views'], '--source' => bootstrapDrawings($this->workspace()), '--allow-dirty' => true])
        ->expectsOutputToContain("loading (Flux's own)")
        ->expectsConfirmation('Migrate the project to [bootstrap]?', 'yes')
        ->expectsOutputToContain('[bootstrap] has nothing for loader-circle, so they were rewritten to the Heroicons Flux draws itself.')
        ->assertSuccessful();

    // The kit's spinners are Flux's again, as they were before Lucide, and
    // no Lucide spinner is left to draw.
    $modal = view_of($project, 'pages/settings/two-factor-setup-modal.blade.php');

    expect($modal)->toContain('<flux:icon.loading/>')
        ->toContain('<flux:icon.loading variant="mini"/>')
        ->not->toContain('loader-circle')
        ->and(file_exists($icons.'/loading.blade.php'))->toBeFalse()
        ->and(file_exists($icons.'/loader-circle.blade.php'))->toBeFalse()
        ->and(lockOf($icons))->not->toHaveKeys(['loading', 'loader-circle']);
});

it("draws Flux's spinner under the project's name with --shadow-only only where the names are one", function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.loading /> <flux:icon.home />']);

    $this->artisan('glyph:migrate', toLucide($project, ['--shadow-only' => true]))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    // `loading` draws Lucide's spinner under Flux's name, which Flux draws
    // itself once that is gone.
    $this->artisan('glyph:migrate', ['--to' => 'bootstrap', '--path' => [$project.'/resources/views'], '--source' => bootstrapDrawings($this->workspace()), '--shadow-only' => true, '--allow-dirty' => true])
        ->expectsConfirmation('Migrate the project to [bootstrap]?', 'yes')
        ->assertSuccessful();

    expect(view_of($project, 'nav.blade.php'))->toBe('<flux:icon.loading /> <flux:icon.home />')
        ->and(file_exists(config('glyph.path').'/loading.blade.php'))->toBeFalse()
        ->and(lockOf(config('glyph.path'))['home'])->toMatchArray(['set' => 'bootstrap', 'name' => 'house']);
});

it("keeps somebody's own spinner where the target set has nothing for Flux", function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home />']);

    file_put_contents(config('glyph.path').'/loading.blade.php', '<svg data-flux-icon><circle r="4"/></svg>');

    $this->artisan('glyph:migrate', ['--to' => 'bootstrap', '--path' => [$project.'/resources/views'], '--dry-run' => true, '--allow-dirty' => true])
        ->expectsOutputToContain('Dry run: nothing was changed.')
        ->doesntExpectOutputToContain('Flux draws its own')
        ->assertSuccessful();

    expect(file_exists(config('glyph.path').'/loading.blade.php'))->toBeTrue();
});

it('asks before it changes anything', function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home />']);

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsOutputToContain('Rewrites 1 name(s) in 1 file(s), writes 18 icon file(s), removes 0.')
        ->expectsConfirmation('Migrate the project to [lucide]?', 'no')
        ->expectsOutputToContain('Nothing was changed.')
        ->assertSuccessful();

    expect(view_of($project, 'nav.blade.php'))->toBe('<flux:icon.home />')
        ->and(glob(config('glyph.path').'/*'))->toBe([]);
});

it('changes nothing without a prompt unless told to', function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home />']);

    $this->artisan('glyph:migrate', toLucide($project, ['--no-interaction' => true]))
        ->expectsOutputToContain('Nothing was changed: pass --yes to migrate without a prompt.')
        ->assertFailed();

    expect(view_of($project, 'nav.blade.php'))->toBe('<flux:icon.home />')
        ->and(glob(config('glyph.path').'/*'))->toBe([]);
});

it('migrates without asking when given --yes', function (string $option) {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home />']);

    $this->artisan('glyph:migrate', toLucide($project, [$option => true, '--no-interaction' => true]))
        ->assertSuccessful();

    expect(view_of($project, 'nav.blade.php'))->toBe('<flux:icon.house />');
})->with(['--yes', '-y']);

it('no longer takes --force for --allow-dirty', function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home />']);

    $this->artisan('glyph:migrate', ['--to' => 'lucide', '--path' => [$project.'/resources/views'], '--force' => true]);
})->throws(InvalidOptionException::class, 'The "--force" option does not exist.');

it('draws the Flux spinner from the target set, and keeps it spinning', function () {
    $project = viewsProject($this->workspace(), ['save.blade.php' => '<flux:icon.loading variant="mini" />']);

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    expect(view_of($project, 'save.blade.php'))->toBe('<flux:icon.loader-circle variant="mini" />');

    foreach (['loading', 'loader-circle'] as $name) {
        expect((string) file_get_contents(config('glyph.path')."/{$name}.blade.php"))
            ->toContain("->add('animate-spin')")
            ->toContain('d="M21 12a9 9 0 1 1-6.219-8.56"');
    }
});

it('draws the target set under the names the project uses with --shadow-only, and rewrites them on a later run', function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:navlist.item icon="home" /> <flux:icon.x-mark />']);
    $icons = (string) config('glyph.path');

    $this->artisan('glyph:migrate', toLucide($project, ['--shadow-only' => true]))
        ->expectsOutputToContain('Moving to [lucide], drawn under the names the project uses')
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    expect(view_of($project, 'nav.blade.php'))->toBe('<flux:navlist.item icon="home" /> <flux:icon.x-mark />')
        ->and((string) file_get_contents($icons.'/home.blade.php'))->toContain('d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"')
        ->and((string) file_get_contents($icons.'/x-mark.blade.php'))->toContain('d="M18 6 6 18"')
        ->and(file_exists($icons.'/house.blade.php'))->toBeFalse()
        ->and(lockOf($icons)['home'])->toMatchArray(['set' => 'lucide', 'name' => 'house']);

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsTable(['Icon', 'Set', 'Lucide', 'Uses'], [
            ['home', 'lucide', 'house', '1'],
            ['x-mark', 'lucide', 'x', '1'],
        ])
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    // `home` is gone, since nothing uses it now, and `x-mark` is still Lucide's
    // `x` for Flux's own components.
    expect(view_of($project, 'nav.blade.php'))->toBe('<flux:navlist.item icon="house" /> <flux:icon.x />')
        ->and(file_exists($icons.'/home.blade.php'))->toBeFalse()
        ->and(lockOf($icons))->not->toHaveKey('home')
        ->and((string) file_get_contents($icons.'/house.blade.php'))->toContain('d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"')
        ->and((string) file_get_contents($icons.'/x.blade.php'))->toContain('d="M18 6 6 18"')
        ->and(lockOf($icons)['x-mark'])->toMatchArray(['set' => 'lucide', 'name' => 'x']);
});

it('leaves a name the map does not know until its guess is accepted', function () {
    $project = viewsProject($this->workspace(), ['edit.blade.php' => '<flux:button icon="pencil" />']);
    $pencil = config('glyph.path').'/pencil.blade.php';

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsTable(['Icon', 'Set', 'Guess', 'Uses'], [['pencil', 'hero', 'pencil', '1']])
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->expectsOutputToContain('Left as they are, since the map does not know them: pencil.')
        ->assertSuccessful();

    expect(file_exists($pencil))->toBeFalse();

    $this->artisan('glyph:migrate', toLucide($project, ['--accept-guesses' => true]))
        ->expectsTable(['Icon', 'Set', 'Lucide', 'Uses'], [['pencil', 'hero', 'pencil (guess)', '1']])
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    expect((string) file_get_contents($pencil))->toContain('d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174');
});

it('leaves what the target set has nothing for as it is', function () {
    config(['glyph.map' => ['home' => ['lucide' => null]]]);

    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home /> <flux:icon.academic-cap />']);

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsOutputToContain('Not in [lucide], so drawn as before')
        ->expectsTable(['Icon', 'Set', 'Concept', 'Uses'], [
            ['academic-cap', 'hero', '-', '1'],
            ['home', 'hero', 'home', '1'],
        ])
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->expectsOutputToContain('[lucide] has nothing for academic-cap, home, so they are drawn as before.')
        ->assertSuccessful();

    expect(view_of($project, 'nav.blade.php'))->toBe('<flux:icon.home /> <flux:icon.academic-cap />')
        ->and(file_exists(config('glyph.path').'/house.blade.php'))->toBeFalse();
});

it('reports what an expression or an array chooses, and draws what it should become', function () {
    $project = viewsProject($this->workspace(), [
        'nav.blade.php' => '<flux:navlist.item :icon="$active ? \'home\' : \'cog\'" />',
        'links.php' => "<?php\n\nreturn [['label' => 'Home', 'icon' => 'home']];\n",
    ]);

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsOutputToContain('Dynamic references, which are not rewritten: change them by hand')
        ->expectsOutputToContain('⤷ home → house, cog → settings')
        ->expectsOutputToContain('⤷ home → house')
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->expectsOutputToContain('Expressions and arrays still name cog, home by the old name')
        ->assertSuccessful();

    // Nothing rewritten, but the icons they should name are there to name.
    expect(view_of($project, 'nav.blade.php'))->toBe('<flux:navlist.item :icon="$active ? \'home\' : \'cog\'" />')
        ->and(view_of($project, 'links.php'))->toContain("'icon' => 'home'")
        ->and(file_exists(config('glyph.path').'/house.blade.php'))->toBeTrue()
        ->and(file_exists(config('glyph.path').'/settings.blade.php'))->toBeTrue();
});

it('migrates only the set --from names', function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home /> <flux:icon.bell />']);
    $bell = config('glyph.path').'/bell.blade.php';

    file_put_contents($bell, "{{-- Tabler Icons (https://tabler.io/icons), MIT licensed. --}}\n<svg></svg>\n");

    $this->artisan('glyph:migrate', toLucide($project, ['--from' => 'hero']))
        ->expectsOutputToContain('tabler, not hero')
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    expect(view_of($project, 'nav.blade.php'))->toBe('<flux:icon.house /> <flux:icon.bell />')
        ->and((string) file_get_contents($bell))->toContain('Tabler Icons');
});

it("keeps somebody's own drawing, and replaces the one flux:icon wrote", function () {
    $project = viewsProject($this->workspace(), ['modal.blade.php' => '<flux:icon.x-mark /> <flux:icon.chevron-down />']);
    $icons = (string) config('glyph.path');

    // Drawn by hand, under a name Flux asks for.
    file_put_contents($icons.'/x-mark.blade.php', '<svg data-drawn="by hand"></svg>');

    // As `flux:icon chevron-down` writes it: it throws when Flux asks for
    // `solid`.
    file_put_contents($icons.'/chevron-down.blade.php', "{{-- Credit: Lucide (https://lucide.dev) --}}\n@php throw new \\Exception('The \"solid\" variant is not supported in Lucide.'); @endphp\n");

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsOutputToContain('its own file, which credits no set')
        ->expectsTable(['Icon', 'Change', 'Draws'], [
            ['check', 'write', 'lucide check, for Flux'],
            ['chevron-down', 'replace lucide', 'lucide chevron-down, for Flux'],
            ['chevron-left', 'write', 'lucide chevron-left, for Flux'],
            ['chevron-right', 'write', 'lucide chevron-right, for Flux'],
            ['chevron-up', 'write', 'lucide chevron-up, for Flux'],
            ['clipboard-document', 'write', 'lucide clipboard, for Flux'],
            ['clipboard-document-check', 'write', 'lucide clipboard-check, for Flux'],
            ['exclamation-triangle', 'write', 'lucide triangle-exclamation-point, for Flux'],
            ['eye', 'write', 'lucide eye, for Flux'],
            ['eye-slash', 'write', 'lucide eye-off, for Flux'],
            ['globe-alt', 'write', 'lucide globe, for Flux'],
            ['loading', 'write', 'lucide loader-circle, for Flux'],
            ['magnifying-glass', 'write', 'lucide search, for Flux'],
            ['minus', 'write', 'lucide minus, for Flux'],
            ['slash', 'write', 'lucide slash, for Flux'],
            ['user', 'write', 'lucide user, for Flux'],
            ['x-mark', 'keep', "somebody's own drawing"],
        ])
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    expect(view_of($project, 'modal.blade.php'))->toBe('<flux:icon.x-mark /> <flux:icon.chevron-down />')
        ->and((string) file_get_contents($icons.'/x-mark.blade.php'))->toBe('<svg data-drawn="by hand"></svg>')
        ->and((string) file_get_contents($icons.'/chevron-down.blade.php'))->not->toContain('throw')
        ->and(lockOf($icons))->not->toHaveKey('x-mark');
});

it('migrates back to Heroicons, which Flux draws itself', function () {
    $project = copiedKit('starter-kit', $this->workspace());

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    // Nothing to fetch: Flux draws every Heroicon.
    $this->artisan('glyph:migrate', ['--to' => 'hero', '--path' => [$project.'/resources/views'], '--allow-dirty' => true, '--offline' => true])
        ->expectsConfirmation('Migrate the project to [hero]?', 'yes')
        ->expectsOutputToContain('Nothing uses book-open-text, chevrons-up-down, folder-git-2, layout-grid any more. They were not written by this package, so they were kept.')
        ->assertSuccessful();

    // Every Heroicon is back as it was, and the kit's own Lucide icons are
    // Heroicons too. Every icon this package wrote is gone, lockfile and all.
    expect(migrationDiff(fixture('projects/starter-kit'), $project))->toMatchSnapshot()
        ->and(file_exists(config('glyph.path').'/.glyph.lock.json'))->toBeFalse();
});

it('refuses to migrate files that are not committed to git', function () {
    $project = copiedKit('starter-kit', $this->workspace());
    $options = ['--to' => 'lucide', '--path' => ['resources/views'], '--source' => fixture('sets/lucide-map')];

    app()->setBasePath($project);

    $this->artisan('glyph:migrate', $options)
        ->expectsOutputToContain('are not in a git repository')
        ->assertFailed();

    git($project, 'init', '--quiet');
    git($project, 'add', '.');
    git($project, 'commit', '--quiet', '-m', 'Starter kit');

    file_put_contents($project.'/resources/views/dashboard.blade.php', '<flux:icon.home />');

    $this->artisan('glyph:migrate', $options)
        ->expectsOutputToContain('have changes that are not committed')
        ->expectsOutputToContain('resources/views/dashboard.blade.php')
        ->assertFailed();

    git($project, 'checkout', '--quiet', '--', '.');

    $this->artisan('glyph:migrate', $options)
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    expect(git($project, 'status', '--porcelain'))->toContain(' M resources/views/layouts/app/sidebar.blade.php');
});

it('refuses to migrate files that git ignores', function () {
    $project = copiedKit('starter-kit', $this->workspace());
    $options = ['--to' => 'lucide', '--path' => ['resources/views'], '--source' => fixture('sets/lucide-map')];

    app()->setBasePath($project);

    file_put_contents($project.'/.gitignore', "resources/views/layouts/app/sidebar.blade.php\n");
    git($project, 'init', '--quiet');
    git($project, 'add', '.');
    git($project, 'commit', '--quiet', '-m', 'Starter kit');

    $this->artisan('glyph:migrate', $options)
        ->expectsOutputToContain('have changes that are not committed')
        ->expectsOutputToContain('resources/views/layouts/app/sidebar.blade.php')
        ->assertFailed();
});

it('migrates beside a file git ignores that it does not change', function () {
    $project = copiedKit('starter-kit', $this->workspace());
    $options = ['--to' => 'lucide', '--path' => ['resources/views'], '--source' => fixture('sets/lucide-map')];

    app()->setBasePath($project);

    file_put_contents($project.'/.gitignore', ".DS_Store\n");
    git($project, 'init', '--quiet');
    git($project, 'add', '.');
    git($project, 'commit', '--quiet', '-m', 'Starter kit');

    touch(config('glyph.path').'/.DS_Store');

    $this->artisan('glyph:migrate', $options)
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();
});

it('refuses to write icons into a directory git ignores', function () {
    $project = copiedKit('starter-kit', $this->workspace());
    $options = ['--to' => 'lucide', '--path' => ['resources/views'], '--source' => fixture('sets/lucide-map')];

    app()->setBasePath($project);

    file_put_contents($project.'/.gitignore', "/resources/views/flux/icon/\n");
    git($project, 'init', '--quiet');
    git($project, 'add', '.');
    git($project, 'commit', '--quiet', '-m', 'Starter kit');

    $this->artisan('glyph:migrate', $options)
        ->expectsOutputToContain('have changes that are not committed')
        ->expectsOutputToContain('resources/views/flux/icon/')
        ->assertFailed();
});

it('stops before changing anything when the set has no drawing it needs', function () {
    $project = copiedKit('starter-kit', $this->workspace());

    // Four Lucide icons, where the kit needs dozens.
    $this->artisan('glyph:migrate', toLucide($project, ['--source' => fixture('sets/lucide')]))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->expectsOutputToContain('[lucide] has no drawing for [chevron-down], [chevron-left]')
        ->expectsOutputToContain('Nothing was changed.')
        ->assertFailed();

    expect(migrationDiff(fixture('projects/starter-kit'), $project))->toStartWith("\nbook-open-text: not written by this package\n")
        ->and(file_exists(config('glyph.path').'/.glyph.lock.json'))->toBeFalse();
});

it('refuses an icon file that would have to draw two icons', function () {
    // A row that gives Lucide's `x-mark` to the grid, where Flux asks for
    // `x-mark` to close things.
    config(['glyph.map' => ['grid' => ['lucide' => 'x-mark']]]);

    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.squares-2x2 />']);

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsOutputToContain('[x-mark] would have to draw both [x] and [x-mark]')
        ->assertFailed();
});

it('makes the target set the application set in its published config', function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home />']);

    (new Filesystem)->ensureDirectoryExists($this->workspace().'/config');
    copy(dirname(__DIR__, 2).'/config/glyph.php', $this->workspace().'/config/glyph.php');

    app()->useConfigPath($this->workspace().'/config');

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->assertSuccessful();

    expect((string) file_get_contents($this->workspace().'/config/glyph.php'))->toContain("'set' => 'lucide',")
        ->and(config('glyph.set'))->toBe('lucide');
});

it('says the cached configuration keeps the old set until it is cached again', function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home />']);

    (new Filesystem)->ensureDirectoryExists($this->workspace().'/config');
    copy(dirname(__DIR__, 2).'/config/glyph.php', $this->workspace().'/config/glyph.php');

    app()->useConfigPath($this->workspace().'/config');
    app()->instance('config_loaded_from_cache', true);

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->expectsOutputToContain('The configuration is cached')
        ->assertSuccessful();
});

it('says how to make the target set the application set where the config is not published', function () {
    $project = viewsProject($this->workspace(), ['nav.blade.php' => '<flux:icon.home />']);

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->expectsOutputToContain("[glyph.set] is still the package's default. Publish the config")
        ->assertSuccessful();
});

it('needs a set to migrate to, and one that is configured', function (array $options, string $error) {
    $this->artisan('glyph:migrate', $options)
        ->expectsOutputToContain($error)
        ->assertFailed();
})->with([
    'no set' => [[], 'Name the set to migrate to'],
    'unknown set' => [['--to' => 'fontawesome'], '--to names [fontawesome], which is not configured'],
    'unknown from' => [['--to' => 'lucide', '--from' => 'fontawesome'], '--from names [fontawesome], which is not configured'],
    'the same set' => [['--to' => 'lucide', '--from' => 'lucide'], '--from and --to both name [lucide]'],
]);

/**
 * Every file in a directory, hidden ones too, and a digest of what it holds.
 *
 * @return array<string, string>
 */
function snapshotOf(string $directory): array
{
    $files = [];

    foreach ((new Filesystem)->allFiles($directory, hidden: true) as $file) {
        $files[str_replace('\\', '/', $file->getRelativePathname())] = (string) md5_file($file->getPathname());
    }

    ksort($files, SORT_STRING);

    return $files;
}

/**
 * A filesystem that fails where a test says, the way a full disk or a file
 * held open would.
 */
function failingFilesystem(?Closure $put = null, ?Closure $move = null): Filesystem
{
    return new class($put, $move) extends Filesystem
    {
        public function __construct(private ?Closure $failPut, private ?Closure $failMove) {}

        public function put($path, $contents, $lock = false)
        {
            return $this->failPut !== null && ($this->failPut)($path) ? false : parent::put($path, $contents, $lock);
        }

        public function move($path, $target)
        {
            return $this->failMove !== null && ($this->failMove)($target) ? false : parent::move($path, $target);
        }
    };
}

it('changes nothing when a file cannot be written', function () {
    $project = copiedKit('starter-kit', $this->workspace());
    $before = snapshotOf($project);

    app()->instance(Filesystem::class, failingFilesystem(put: fn (string $path): bool => str_contains($path, '/.sidebar.blade.php.')));

    // One expectation for the error line: Laravel 12 counts a line it writes
    // toward only the first expectation the line matches.
    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->expectsOutputToContain('sidebar.blade.php] could not be written. Nothing was changed.')
        ->assertFailed();

    expect(snapshotOf($project))->toBe($before)
        ->and(config('glyph.set'))->toBe('hero');
});

it('puts back what it changed when a file cannot be moved into place halfway', function () {
    $project = copiedKit('starter-kit', $this->workspace());
    $before = snapshotOf($project);

    // The lockfile is moved in after the icons and the views.
    app()->instance(Filesystem::class, failingFilesystem(move: fn (string $target): bool => str_ends_with($target, '/.glyph.lock.json')));

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->expectsOutputToContain('.glyph.lock.json]. Nothing was changed.')
        ->assertFailed();

    expect(snapshotOf($project))->toBe($before)
        ->and(config('glyph.set'))->toBe('hero');
});

it('says nothing was changed when a file it changes cannot be moved aside', function () {
    $project = copiedKit('starter-kit', $this->workspace());
    $before = snapshotOf($project);

    // The sidebar is moved aside before its new copy is moved in.
    app()->instance(Filesystem::class, failingFilesystem(move: fn (string $target): bool => str_contains($target, '/.sidebar.blade.php.') && str_ends_with($target, '.old')));

    $this->artisan('glyph:migrate', toLucide($project))
        ->expectsConfirmation('Migrate the project to [lucide]?', 'yes')
        ->expectsOutputToContain('.old]. Nothing was changed.')
        ->doesntExpectOutputToContain('could not all be undone')
        ->assertFailed();

    expect(snapshotOf($project))->toBe($before)
        ->and(config('glyph.set'))->toBe('hero');
});
