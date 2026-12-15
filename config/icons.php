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
    | Cache
    |--------------------------------------------------------------------------
    |
    | Where fetched sets are kept, so that a set is downloaded once per version
    | rather than once per run. Nothing here is read when a page renders, and
    | deleting it costs one download. The directory ignores itself in git.
    |
    */

    'cache' => storage_path('framework/icons'),

    /*
    |--------------------------------------------------------------------------
    | GitHub Token
    |--------------------------------------------------------------------------
    |
    | A set read from GitHub asks GitHub's API which commit its ref is. The
    | API allows 60 requests an hour to an address that sends no token, which
    | a shared CI runner can use up. Any token works, with no scopes, and it
    | is sent to `api.github.com` only.
    |
    */

    'github_token' => env('GITHUB_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Scan Paths
    |--------------------------------------------------------------------------
    |
    | Where `icons:scan` and `icons:migrate` look for icon references when a
    | run passes no `--path`. `config` is here for navigation arrays such as
    | `'icon' => 'home'` kept in a config file.
    |
    */

    'paths' => [
        resource_path('views'),
        app_path(),
        config_path(),
    ],

    /*
    |--------------------------------------------------------------------------
    | Icon Sets
    |--------------------------------------------------------------------------
    |
    | Where each set's drawings come from and how its files are laid out.
    |
    | A set is fetched either from npm (`npm`, `version` and `path`) or from a
    | GitHub repository (`repo`, `ref` and `path`). The version is pinned on
    | purpose: sets rename icons between releases, so an unpinned set would let
    | a name that works today stop resolving without any error. A tag can be
    | moved, so a repository set may also pin `commit`, the full SHA the tag
    | must be; it is then fetched at that commit.
    |
    | `styles` maps `outline` and `solid` to the drawing each has at each pixel
    | size. Flux's `outline` and `solid` variants read the 24px drawings, `mini`
    | reads 20px and `micro` reads 16px. A size a style has no drawing for
    | borrows the largest one that style has, and a style a set has no drawing
    | for borrows the other one, so every variant renders for every set.
    |
    | A drawing is a path with `{name}` in it, or a list of paths tried in order
    | where a set spells one style two ways. `{head}` and `{tail}` split a name
    | at its last hyphen, for a marker that sits inside the name. `flatten`
    | reads a set that files its drawings in folders its names do not mention.
    |
    | `aliases` is where a set records the names an icon used to have: a JSON
    | file beside each drawing with an `aliases` list, the way Lucide keeps
    | them. They are read into the set's manifest, so an icon referenced by a
    | name the set has since dropped is still recognised.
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
            'aliases' => '{name}.json',
            'notice' => 'Lucide (https://lucide.dev), ISC licensed.',
            'styles' => [
                'outline' => [
                    24 => '{name}.svg',
                ],
            ],
        ],

        'tabler' => [
            'npm' => '@tabler/icons',
            'version' => '3.58.0',
            'path' => 'icons',
            'notice' => 'Tabler Icons (https://tabler.io/icons), MIT licensed.',
            'styles' => [
                'outline' => [
                    24 => 'outline/{name}.svg',
                ],
                'solid' => [
                    24 => 'filled/{name}.svg',
                ],
            ],
        ],

        'phosphor' => [
            'npm' => '@phosphor-icons/core',
            'version' => '2.1.1',
            'path' => 'assets',
            'notice' => 'Phosphor Icons (https://phosphoricons.com), MIT licensed.',
            'styles' => [
                'outline' => [
                    24 => 'regular/{name}.svg',
                ],
                'solid' => [
                    24 => 'fill/{name}-fill.svg',
                ],
            ],
        ],

        'bootstrap' => [
            'npm' => 'bootstrap-icons',
            'version' => '1.13.2',
            'path' => 'icons',
            'notice' => 'Bootstrap Icons (https://icons.getbootstrap.com), MIT licensed.',
            'styles' => [
                'outline' => [
                    24 => '{name}.svg',
                ],
                'solid' => [
                    // `person-x` fills as `person-fill-x`: the marker belongs to
                    // the figure, not to the badge on it.
                    24 => ['{name}-fill.svg', '{head}-fill-{tail}.svg'],
                ],
            ],
        ],

        'remix' => [
            'npm' => 'remixicon',
            'version' => '4.9.1',
            'path' => 'icons',
            // Filed by category (`icons/System/close-line.svg`), which no name
            // says, so the set is read as one flat directory.
            'flatten' => true,
            'notice' => 'Remix Icon (https://remixicon.com), Remix Icon License v1.0.',
            'styles' => [
                'outline' => [
                    24 => ['{name}-line.svg', '{name}.svg'],
                ],
                'solid' => [
                    24 => '{name}-fill.svg',
                ],
            ],
        ],

        'material' => [
            'npm' => '@material-symbols/svg-400',
            'version' => '0.51.0',
            'path' => 'outlined',
            'notice' => 'Material Symbols (https://fonts.google.com/icons), Apache 2.0 licensed.',
            'styles' => [
                'outline' => [
                    24 => '{name}.svg',
                ],
                'solid' => [
                    24 => '{name}-fill.svg',
                ],
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Mapping Overrides
    |--------------------------------------------------------------------------
    |
    | Rows added to, or changed in, the package's own mapping between sets. A
    | row is keyed by concept and names the icon each set draws for it. A row
    | that exists already keeps the sets this one does not mention. `null`
    | says a set has nothing for that concept, and a list names the icon to
    | draw first and then other names the set uses for the same thing.
    |
    |     'close' => ['tabler' => 'x'],
    |     'invoice' => ['hero' => 'document-text', 'lucide' => 'receipt'],
    |
    */

    'map' => [],

];
