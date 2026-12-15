<?php

declare(strict_types=1);

use Flux\FluxServiceProvider;
use Onelegdev\Icons\Facades\Icons;
use Onelegdev\Icons\Mapping\IconMap;
use Onelegdev\Icons\Sets\SetRepository;

/*
 * Every icon Flux, Flux Pro and the Livewire starter kit draw by name: what a
 * migration has to reach. Read from Flux 2.22, Flux Pro 2.22, and the kit's
 * `main`, `teams`, `workos` and `workos-teams` branches. Icons they draw as
 * inline SVG are not here: no icon file reaches those.
 */
const FLUX_DRAWS = ['hero' => [
    'check', 'chevron-down', 'chevron-left', 'chevron-right', 'chevron-up', 'clipboard-document',
    'clipboard-document-check', 'exclamation-triangle', 'eye', 'eye-slash', 'globe-alt', 'loading',
    'magnifying-glass', 'minus', 'slash', 'user', 'x-mark',
]];

const FLUX_PRO_DRAWS = ['hero' => [
    'calendar', 'check', 'chevron-down', 'chevron-left', 'chevron-right', 'chevron-up-down', 'clipboard-document',
    'clipboard-document-check', 'clock', 'cloud-arrow-up', 'document', 'eye-dropper', 'globe-alt', 'loading',
    'magnifying-glass', 'minus', 'plus', 'x-mark',
]];

const STARTER_KIT_DRAWS = [
    'hero' => [
        'arrow-path', 'arrow-right-start-on-rectangle', 'bars-2', 'check', 'chevron-down', 'chevron-right', 'cog',
        'computer-desktop', 'document-duplicate', 'envelope', 'eye', 'eye-slash', 'finger-print', 'home',
        'information-circle', 'key', 'loading', 'lock-closed', 'magnifying-glass', 'moon', 'plus', 'qr-code', 'sun',
        'trash', 'user-plus', 'users', 'x-circle', 'x-mark',
    ],
    // The four icons the kit ships in `resources/views/flux/icon`.
    'lucide' => ['book-open-text', 'chevrons-up-down', 'folder-git-2', 'layout-grid'],
];

/**
 * The icons Flux draws itself, which every Flux application has without
 * generating one: the Heroicons, and Flux's own spinner.
 *
 * @return list<string>
 */
function fluxIcons(): array
{
    $flux = dirname((string) (new ReflectionClass(FluxServiceProvider::class))->getFileName(), 2);

    return array_map(
        fn (string $path): string => basename($path, '.blade.php'),
        glob($flux.'/stubs/resources/views/flux/icon/*.blade.php') ?: [],
    );
}

it('ships the manifest of the release each set pins', function () {
    $sets = app(SetRepository::class);

    foreach ($sets->all() as $name => $set) {
        $manifest = $sets->manifest($name);

        expect($manifest)->not->toBeNull("There is no manifest of [{$name}]. Run `composer manifests`.")
            ->and($manifest?->set)->toBe($name)
            ->and($manifest?->version)->toBe($set->version, "The manifest of [{$name}] is not of the release it pins. Run `composer manifests`.")
            ->and($manifest?->names())->not->toBeEmpty();
    }
});

it('names only icons the pinned release of each set draws', function () {
    $sets = app(SetRepository::class);
    $flux = fluxIcons();

    foreach (Icons::map()->concepts() as $key => $concept) {
        foreach ($concept->sets() as $set) {
            expect($sets->has($set))->toBeTrue("[{$key}] names icons in [{$set}], which is not a shipped set.");

            $manifest = $sets->manifest($set);

            foreach ($concept->names($set) as $name) {
                // Flux's own spinner is what an application on Heroicons has.
                if ($set === 'hero' && in_array($name, $flux, true)) {
                    continue;
                }

                $now = $manifest?->resolve($name);

                expect($manifest?->has($name))->toBeTrue(match (true) {
                    $now !== null => "[{$key}] names [{$set}] icon [{$name}], which is [{$now}] in {$set} {$manifest?->version}.",
                    default => "[{$key}] names [{$set}] icon [{$name}], which {$set} {$manifest?->version} does not draw.",
                });
            }
        }
    }
});

it('names every concept in every shipped set, or says the set has nothing for it', function () {
    $sets = array_keys(app(SetRepository::class)->all());

    foreach (Icons::map()->concepts() as $key => $concept) {
        expect($concept->sets())->toEqualCanonicalizing($sets, "[{$key}] does not say what each shipped set draws for it.");
    }

    expect(Icons::map()->concepts())->toHaveCount(46);
});

it('lacks only the icons no set draws on purpose', function () {
    $gaps = [];

    foreach (Icons::map()->concepts() as $key => $concept) {
        foreach ($concept->sets() as $set) {
            if ($concept->lacks($set)) {
                $gaps[$set][] = $key;
            }
        }
    }

    ksort($gaps);

    // Heroicons and Lucide draw everything Flux and the starter kit ask for.
    expect($gaps)->toBe([
        'bootstrap' => ['loading'],
        'material' => ['slash'],
        'phosphor' => ['clipboard-check', 'slash'],
        'remix' => ['clipboard-check', 'slash'],
    ]);
});

it('reads a Heroicon Flux draws inside its own components in every set', function (string $set, string $hero, string $name) {
    expect(Icons::map()->map('hero', $hero, $set))->toBe($name)
        ->and(Icons::map()->map($set, $name, 'hero'))->toBe($hero);
})->with([
    ['tabler', 'x-mark', 'x'],
    ['phosphor', 'chevron-down', 'caret-down'],
    ['bootstrap', 'magnifying-glass', 'search'],
    ['remix', 'chevron-up-down', 'expand-up-down'],
    ['material', 'loading', 'progress_activity'],
]);

it('has a row for every icon drawn by name inside', function (string $who, array $draws) {
    $map = Icons::map();

    foreach ($draws as $set => $names) {
        foreach ($names as $name) {
            expect($map->concept($set, $name)?->usedBy($who))->toBeTrue("[{$who}] draws [{$set}] icon [{$name}], which has no row used by [{$who}].");
        }
    }

    // And no row says it is drawn by something that does not draw it.
    foreach ($map->concepts() as $key => $concept) {
        if (! $concept->usedBy($who)) {
            continue;
        }

        $drawn = array_filter(
            $draws,
            fn (array $names, string $set): bool => array_intersect($concept->names($set), $names) !== [],
            ARRAY_FILTER_USE_BOTH,
        );

        expect($drawn)->not->toBeEmpty("[{$key}] says [{$who}] draws it, and [{$who}] does not.");
    }
})->with([
    'flux' => ['flux', FLUX_DRAWS],
    'flux pro' => ['flux-pro', FLUX_PRO_DRAWS],
    'the starter kit' => ['starter-kit', STARTER_KIT_DRAWS],
]);

it('reads the Lucide of the React and Svelte kits as the Heroicons of the Livewire kit', function (string $lucide, string $hero) {
    expect(Icons::map()->map('lucide', $lucide, 'hero'))->toBe($hero);
})->with([
    ['book-open', 'book-open'],
    ['check', 'check'],
    ['chevron-down', 'chevron-down'],
    ['chevrons-up-down', 'chevron-up-down'],
    ['copy', 'document-duplicate'],
    ['eye', 'eye'],
    ['eye-off', 'eye-slash'],
    ['folder', 'folder'],
    ['folder-git-2', 'folder'],
    ['info', 'information-circle'],
    ['key-round', 'key'],
    ['layout-grid', 'squares-2x2'],
    ['loader-circle', 'loading'],
    ['lock-keyhole', 'lock-closed'],
    ['log-out', 'arrow-right-start-on-rectangle'],
    ['mail', 'envelope'],
    ['menu', 'bars-2'],
    ['monitor', 'computer-desktop'],
    ['moon', 'moon'],
    ['plus', 'plus'],
    ['refresh-cw', 'arrow-path'],
    ['search', 'magnifying-glass'],
    ['settings', 'cog'],
    ['sun', 'sun'],
    ['user-plus', 'user-plus'],
    ['users', 'users'],
    ['x', 'x-mark'],
    // Names the kits import that Lucide has since renamed.
    ['loader-2', 'loading'],
    ['trash-2', 'trash'],
]);

it('finds an icon by a name Lucide has since dropped', function (string $lucide, string $hero) {
    expect(Icons::map()->map('lucide', $lucide, 'hero'))->toBe($hero);
})->with([
    ['triangle-alert', 'exclamation-triangle'],
    ['fingerprint', 'finger-print'],
    ['home', 'home'],
    ['x-circle', 'x-circle'],
]);

it('draws a Heroicon in Lucide by the name the pinned release has', function () {
    $map = Icons::map();

    expect($map->map('hero', 'exclamation-triangle', 'lucide'))->toBe('triangle-exclamation-point')
        ->and($map->map('hero', 'finger-print', 'lucide'))->toBe('fingerprint-pattern')
        ->and($map->map('hero', 'folder', 'lucide'))->toBe('folder')
        ->and($map->map('hero', 'loading', 'lucide'))->toBe('loader-circle')
        ->and($map->get('loading')?->class)->toBe('animate-spin');
});

it('puts the application rows over the package rows', function () {
    config(['icons.map' => [
        'close' => ['tabler' => 'x'],
        'invoice' => ['hero' => 'document-text', 'lucide' => 'receipt'],
    ]]);

    $map = app(IconMap::class);

    expect($map->map('hero', 'x-mark', 'tabler'))->toBe('x')
        ->and($map->map('hero', 'x-mark', 'lucide'))->toBe('x')
        ->and($map->map('lucide', 'receipt', 'hero'))->toBe('document-text')
        ->and($map->concepts())->toHaveCount(47);
});

it('says which row of the application clashes with the package', function () {
    config(['icons.map' => ['dismiss' => ['hero' => 'x-mark']]]);

    Icons::map();
})->throws(InvalidArgumentException::class, 'The icon map gives [hero] icon [x-mark] to both [close] and [dismiss].');

it('has no manifest for a set the package does not ship one for', function () {
    config(['icons.sets.drawn' => ['styles' => ['outline' => [24 => '{name}.svg']]], 'icons.sets.Drawn' => ['styles' => ['outline' => [24 => '{name}.svg']]]]);

    $sets = app(SetRepository::class);

    expect($sets->manifest('drawn'))->toBeNull()
        ->and($sets->manifest('Drawn'))->toBeNull()
        ->and($sets->manifest('../hero'))->toBeNull()
        ->and($sets->manifests())->toHaveKeys(['hero', 'lucide'])->not->toHaveKeys(['drawn', 'Drawn']);
});

it('refuses to place a manifest outside its directory', function () {
    app(SetRepository::class)->manifestPath('../hero');
})->throws(InvalidArgumentException::class, '[../hero] cannot name a manifest.');

it('reads each manifest once, however often it is asked for', function () {
    $sets = app(SetRepository::class);

    expect($sets->manifest('hero'))->toBe($sets->manifest('hero'))
        ->and($sets->manifests()['hero'])->toBe($sets->manifest('hero'))
        ->and(Icons::map())->not->toBe(Icons::map());
});
