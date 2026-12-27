---
description: The seven sets Glyph ships, how to pin their versions and how to add a set of your own.
---

# Icon sets

| Name | Set | Source | Pinned | Styles |
|---|---|---|---|---|
| `hero` | [Heroicons](https://heroicons.com) | npm `heroicons` | 2.2.0 | Outline, solid, small sizes |
| `lucide` | [Lucide](https://lucide.dev) | GitHub `lucide-icons/lucide` | 1.91.0 | Outline |
| `tabler` | [Tabler Icons](https://tabler.io/icons) | npm `@tabler/icons` | 3.58.0 | Outline, solid |
| `phosphor` | [Phosphor Icons](https://phosphoricons.com) | npm `@phosphor-icons/core` | 2.1.1 | Outline, solid |
| `bootstrap` | [Bootstrap Icons](https://icons.getbootstrap.com) | npm `bootstrap-icons` | 1.13.2 | Outline, solid |
| `remix` | [Remix Icon](https://remixicon.com) | npm `remixicon` | 4.9.1 | Outline, solid |
| `material` | [Material Symbols](https://fonts.google.com/icons) | npm `@material-symbols/svg-400` | 0.51.0 | Outline, solid |

Not every icon in a set has a solid drawing. `php artisan glyph:sets` shows the sets as your app has them configured, and which are downloaded.

Each set has its own licence. Glyph writes the set's notice into every icon it generates; keep it there.

## Pin another version

Publish the config and change `version` for a set from npm, or `ref` for one from GitHub. Then follow [keeping icons up to date](/docs/guides/updating).

Glyph ships a list of the names in each release it pins, and the [icon map](/docs/customizing/icon-map) is written for those. If you pin a release where an icon in the map has another name, a migration to that set stops and names the icon. Correct it in [`map`](/docs/customizing/icon-map#add-or-change-a-row).

## Pin a commit

A tag on GitHub can be moved to other code. Glyph records the commit behind a tag in the lockfile, and refuses to read the set if the tag later points somewhere else. If you've checked the new commit and trust it, pin it next to `ref`:

```php title="config/glyph.php"
'lucide' => [
    'repo' => 'lucide-icons/lucide',
    'ref' => '1.91.0',
    'commit' => '<40-character sha>',
    // ...
],
```

The set is then always fetched at that commit. Sets from npm need no such pin: every download is checked against the hash the registry states for it.

## Add a set

Add an entry under `sets`. This one reads SVGs from a repository that has an `icons` folder with `outline` and `filled` in it:

```php title="config/glyph.php"
'sets' => [
    // ...

    'acme' => [
        'repo' => 'acme/icons',
        'ref' => 'v1.0.0',
        'path' => 'icons',
        'notice' => 'Acme Icons (https://icons.acme.com), MIT licensed.',
        'styles' => [
            'outline' => [24 => 'outline/{name}.svg'],
            'solid' => [24 => 'filled/{name}.svg'],
        ],
    ],
],
```

```bash
php artisan glyph:add acme.logo
```

| Key | What it does |
|---|---|
| `npm`, `version` | The npm package and its version |
| `repo`, `ref` | The GitHub repository, as `owner/name`, and its tag, branch or commit |
| `commit` | The full SHA `ref` must be. Only with `repo` |
| `path` | The folder in the package or repository that holds the drawings |
| `styles` | [Where each drawing is](#styles). Required |
| `notice` | The licence notice written into every icon. Include the set's URL, which is how a scan recognises an icon file that isn't in the lockfile |
| `flatten` | `true` when the drawings are in subfolders that aren't part of their names |
| `aliases` | A JSON file beside each drawing that lists its old names, such as `{name}.json`. Glyph reads it only when it builds the name lists it ships |

Use either `npm` or `repo`. Leave both out for a set you always read with `--from`.

### Styles

`styles` maps `outline`, `solid` or both to a path for each size in pixels. `{name}` is the icon's name:

```php
'styles' => [
    'outline' => [24 => '24/outline/{name}.svg'],
    'solid' => [
        24 => '24/solid/{name}.svg',
        20 => '20/solid/{name}.svg',
        16 => '16/solid/{name}.svg',
    ],
],
```

Flux shows `outline` and `solid` at 24 px, `mini` at 20 px and `micro` at 16 px. A size or style you leave out uses another drawing, as described under [variants](/docs/guides/adding-icons#variants), so one outline at 24 px is enough.

Give a list when a set spells its files in more than one way. The first file that exists is used. `{head}` and `{tail}` are the parts before and after the name's last hyphen, so this finds `person-x` as `person-fill-x.svg`:

```php
24 => ['{name}-fill.svg', '{head}-fill-{tail}.svg'],
```

### Migrate to your own set

The icon map has no names for a set you add. Before you migrate to it, [add its names to the map](/docs/customizing/icon-map#add-or-change-a-row). Icons without one stay as they are.

## What a drawing may contain

An SVG ends up in a Blade file that runs in your app, so Glyph keeps only what draws a shape. It refuses a drawing with scripts, event handlers, style sheets, links that leave the drawing, or anything Blade or PHP would run.
