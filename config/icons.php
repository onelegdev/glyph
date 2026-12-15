<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Icon Set
    |--------------------------------------------------------------------------
    |
    | The set this application draws its icons from, as a key of `sets` below.
    | `icons:add` reads from it when a run names no set, and `icons:migrate`
    | writes the set it migrated to back here.
    |
    */

    'set' => 'hero',

    /*
    |--------------------------------------------------------------------------
    | Target
    |--------------------------------------------------------------------------
    |
    | What the generated icons are and where they are written. `flux` writes
    | one Blade component per icon into `resources/views/flux/icon`. Flux looks
    | there before it looks at its own stubs, so an icon written there also
    | replaces the one Flux draws inside its own components.
    |
    */

    'target' => 'flux',

    'path' => resource_path('views/flux/icon'),

    /*
    |--------------------------------------------------------------------------
    | Scan Paths
    |--------------------------------------------------------------------------
    |
    | Where `icons:scan` and `icons:migrate` look for icon references when a
    | run passes no `--path`.
    |
    */

    'paths' => [
        resource_path('views'),
        app_path(),
    ],

    /*
    |--------------------------------------------------------------------------
    | Icon Sets
    |--------------------------------------------------------------------------
    |
    | Where each set's drawings come from and how its files are laid out.
    |
    | A set is fetched either from npm (`npm` and `version`) or from a GitHub
    | repository (`repo`, `ref` and `path`). The version is pinned on purpose:
    | sets rename icons between releases, so an unpinned set would let a name
    | that works today stop resolving without any error.
    |
    | `styles` maps a style to the drawing it has at each pixel size. A size a
    | style has no drawing for borrows the largest one that style has. Flux's
    | `outline` and `solid` variants read the 24px drawings, `mini` reads 20px
    | and `micro` reads 16px.
    |
    */

    'sets' => [

        'hero' => [
            'npm' => 'heroicons',
            'version' => '2.2.0',
            'notice' => 'Heroicons (https://heroicons.com), MIT licensed.',
            'styles' => [
                'outline' => [
                    24 => '24/outline/{name}.svg',
                ],
                'solid' => [
                    24 => '24/solid/{name}.svg',
                    20 => '20/solid/{name}.svg',
                    16 => '16/solid/{name}.svg',
                ],
            ],
        ],

        'lucide' => [
            // The repository rather than `lucide-static`: the `.json` file next
            // to each drawing lists the names it used to have.
            'repo' => 'lucide-icons/lucide',
            'ref' => '1.91.0',
            'path' => 'icons',
            'notice' => 'Lucide (https://lucide.dev), ISC licensed.',
            'styles' => [
                'outline' => [
                    24 => '{name}.svg',
                ],
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Mapping Overrides
    |--------------------------------------------------------------------------
    |
    | Rows added to, or replacing rows in, the package's own mapping between
    | sets. A row is keyed by concept and names the icon each set draws for it.
    | `null` says a set has nothing for that concept.
    |
    |     'close' => ['hero' => 'x-mark', 'lucide' => 'x'],
    |
    */

    'map' => [],

];
