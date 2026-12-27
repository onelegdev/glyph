---
description: Every Artisan command Glyph adds, with its options.
---

# Commands

| Command | What it does |
|---|---|
| [`glyph:add`](#glyphadd) | Adds icons as Flux components |
| [`glyph:sets`](#glyphsets) | Lists the sets and their versions |
| [`glyph:scan`](#glyphscan) | Reports the icons a project uses |
| [`glyph:migrate`](#glyphmigrate) | Moves a project to another set |
| [`glyph:status`](#glyphstatus) | Compares generated icons with their set |

`php artisan about` also has a Glyph section with the default set, the icon folder, the cache and how many icons are generated.

## glyph:add

```bash
php artisan glyph:add lucide.bell tabler.rocket
```

Without names it searches a set. See [adding icons](/docs/guides/adding-icons).

| Option | What it does |
|---|---|
| `--set=` | The set to read names without a prefix from |
| `--from=` | A directory of SVGs to read instead of downloading the set |
| `--ref=` | The version (npm) or ref (GitHub) to read instead of the pinned one |
| `--offline` | Use only downloaded sets, and fail rather than download |
| `--force` | Overwrite icons that exist |

Fails when a name isn't in its set. The other icons are still written.

## glyph:sets

```bash
php artisan glyph:sets
```

Lists each set's source, version, styles and whether it's downloaded. `partly` means that only single icons are, which isn't enough for `--offline`.

## glyph:scan

```bash
php artisan glyph:scan
```

Changes nothing. See [scanning a project](/docs/guides/scanning).

| Option | What it does |
|---|---|
| `--path=` | A file or directory to scan instead of `glyph.paths`. Can be repeated |
| `--json` | Print the report as JSON |
| `--fail-on-missing` | Exit with a failure when an icon has no file and isn't one of Flux's |

## glyph:migrate

```bash
php artisan glyph:migrate --to=lucide --dry-run
```

Shows its plan and asks before it changes anything. See [migrating to another set](/docs/guides/migrating).

| Option | What it does |
|---|---|
| `--to=` | The set to migrate to. Required |
| `--from=` | Migrate only the icons from this set |
| `--path=` | A file or directory to migrate instead of `glyph.paths`. Can be repeated |
| `--dry-run` | Show the plan and change nothing |
| `--shadow-only` | Keep the names, and draw the new set's icons under them |
| `--accept-guesses` | Also migrate icons the map doesn't know, to the new set's icon of the same name |
| `--source=` | A directory of the new set's SVGs to read instead of downloading it |
| `--ref=` | The version or ref of the new set to read instead of the pinned one |
| `--offline` | Use only downloaded sets, and fail rather than download |
| `--allow-dirty` | Migrate even if the files it changes aren't committed to git |
| `-y`, `--yes` | Migrate without asking. Required where there is no prompt |

::: warning
`--from` is a set here, but a directory in `glyph:add` and `glyph:status`. The directory option of `glyph:migrate` is `--source`.
:::

## glyph:status

```bash
php artisan glyph:status
```

See [keeping icons up to date](/docs/guides/updating).

| Option | What it does |
|---|---|
| `--set=` | Check only the icons from this set |
| `--from=` | A directory of SVGs to compare with instead of downloading the set |
| `--ref=` | The version or ref to compare with instead of the pinned one |
| `--offline` | Use only downloaded sets, and fail rather than download |
| `--update` | Regenerate the icons that were redrawn or renamed |

`--from` and `--ref` need `--set` when your icons come from more than one set. The command fails only when a set couldn't be checked, not when icons have changed.
