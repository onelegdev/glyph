---
description: Generate icons from any set, search a set, and use the icons in Flux.
---

# Adding icons

Name the icons to add, each with its set:

```bash
php artisan glyph:add lucide.bell tabler.rocket
```

```text
bell ............................................. lucide 1.91.0
rocket ........................................... tabler 3.58.0

 INFO  2 icon(s) written to resources/views/flux/icon.
```

A name without a prefix is read from your [default set](/docs/getting-started/installation#choose-your-set), or from the one in `--set`:

```bash
php artisan glyph:add bell rocket --set=lucide
```

Use the names the set itself uses. Each set's website lists them.

## Use the icons

The set isn't part of the icon's name in Blade. `lucide.bell` becomes `bell`:

```blade
<flux:icon.bell />
<flux:icon name="bell" variant="mini" />
<flux:button icon="bell">Notifications</flux:button>
<flux:button icon:trailing="rocket">Launch</flux:button>
```

::: warning One file per name
Since the set isn't part of the name, `lucide.bell` and `tabler.bell` are the same file. An icon also replaces the one Flux uses under that name in its own components. Adding `lucide.check` changes the check mark in Flux's components too.
:::

## Search a set

Run the command without names to search a set and pick icons from a list:

```bash
php artisan glyph:add --set=phosphor
```

This downloads the whole set the first time.

## Variants

Flux asks an icon for one of four variants, and its own components choose between them. Every icon Glyph writes answers all four:

| Variant | Size | Drawing |
|---|---|---|
| `outline` | 24 px | The set's outline |
| `solid` | 24 px | The set's solid drawing, or the outline if there is none |
| `mini` | 20 px | A drawing made for 20 px, or the outline shrunk |
| `micro` | 16 px | A drawing made for 16 px, or the outline shrunk |

Only Heroicons has drawings made for the small sizes. In the other sets, a stroked outline gets a slightly heavier stroke when it shrinks, so it keeps its weight. Lucide has no solid style, so its `solid` shows the outline.

A spinner the [icon map](/docs/customizing/icon-map) knows, such as Lucide's `loader-circle`, spins the way Flux's own `loading` does.

## Replace an icon

Glyph keeps a file that already exists and reports `exists, kept`. Pass `--force` to overwrite it:

```bash
php artisan glyph:add tabler.bell --force
```

To refresh icons after a new release of a set, use [`glyph:status --update`](/docs/guides/updating) instead.

## Use a local copy of a set

`--from` reads SVGs from a directory instead of downloading them:

```bash
php artisan glyph:add lucide.bell --from=./icons
```

The directory must be laid out as the set's [`styles`](/docs/customizing/icon-sets#styles) describe. For Lucide that is `bell.svg` at the top; for Heroicons, `24/outline/bell.svg` and so on. Icons read this way record no version, so [`glyph:status`](/docs/guides/updating#icons-read-from-a-directory) can only compare them with a directory.

## Edit an icon

Don't edit a generated file: `--force`, `glyph:status --update` and `glyph:migrate` write over it. To draw an icon of your own, create the file under a name of its own in `resources/views/flux/icon`. A file that isn't in the lockfile and credits no set is treated as your drawing, and a migration leaves it alone.
