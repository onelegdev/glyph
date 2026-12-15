---
name: glyph-development
description: >
  Add Flux icons from Heroicons, Lucide, Tabler, Phosphor, Bootstrap Icons,
  Remix Icon or Material Symbols with onelegdev/glyph, and move a Laravel
  project's icons, including the ones Flux draws itself, from one set to another.
license: MIT
metadata:
  author: Oneleggedswede
---

# Glyph

Use this skill when a Laravel application that uses Flux needs an icon from a set other than Heroicons, needs to switch icon sets, or needs to keep generated icons current.

## Primary Goal

- give the application the icons it asks for through `onelegdev/glyph` Artisan commands, never by hand-written or hand-edited icon files

## Workflow

### 1. Inspect the app

- confirm `livewire/flux` is installed: the generated icons are Flux icon components
- look in `resources/views/flux/icon/` for existing icons and `.glyph.lock.json`, which records what this package wrote
- read `glyph.set` in `config/glyph.php` if it is published; otherwise the app's set is `hero`

### 2. Install and configure

```bash
composer require onelegdev/glyph
php artisan vendor:publish --tag="glyph-config"
```

Publish the config only to change `glyph.set`, pin another release in `glyph.sets`, add a set, or add rows to `glyph.map`.

### 3. Add icons

```bash
php artisan glyph:add lucide.bell tabler.rocket
php artisan glyph:add bell --set=phosphor
```

- `set.name` reads from that set; a bare name reads from `glyph.set` or `--set`
- the icon is written as `resources/views/flux/icon/{name}.blade.php` and used as `<flux:icon.bell />` or `icon="bell"`
- every icon answers `outline`, `solid`, `mini` and `micro`; an existing file is kept unless `--force`
- `php artisan glyph:sets` lists the sets and the release each is pinned to

### 4. Move a project to another set

```bash
php artisan glyph:scan
php artisan glyph:migrate --to=lucide --dry-run
php artisan glyph:migrate --to=lucide
```

- in CI, `php artisan glyph:scan --fail-on-missing` fails when a used icon has no file and is not drawn by Flux
- commit first: `glyph:migrate` refuses uncommitted files it would change, so `git diff` shows the migration and `git checkout` undoes it
- read the dry run: it lists renames, guesses (moved only with `--accept-guesses`), names the target set lacks (rewritten to the Heroicon Flux draws, marked `Flux's own`, where there is one), and dynamic references
- it rewrites names written out in Flux tags and icon attributes (`<flux:icon.x-mark />`, `icon="x-mark"`, `:icon="'x-mark'"`), generates the target set's icons, draws the icons Flux uses inside its own components under the names Flux asks for, and sets `glyph.set` in a published config
- after it runs, change each reported dynamic reference (`:icon="$x"`, `'icon' => 'home'`) by hand to the name the report gives; its icon is already generated
- `--shadow-only` rewrites no views and draws the target set under the names the project already uses

### 5. Keep icons current

```bash
php artisan glyph:status
php artisan glyph:status --update
```

- run after bumping a set's pinned release: it says which icons were redrawn, renamed or dropped upstream
- `--update` regenerates redrawn and renamed icons under the names the views already use

## Rules, References, and Templates

Read before executing:

- `config/glyph.php`: `set`, `path`, `paths`, `sets`, `map`
- `README.md` of `onelegdev/glyph`: options of every command, and which icons each set lacks

## Examples

- "Use Lucide's `rocket` in the sidebar": `php artisan glyph:add lucide.rocket`, then `<flux:navlist.item icon="rocket">`.
- "Switch the app from Heroicons to Phosphor": commit, run `php artisan glyph:migrate --to=phosphor --dry-run`, review it with the user, then run it with `--yes` in place of `--dry-run` once they accept it, and fix the dynamic references it lists.
- "Migrate our invoice icon too": add a row to `glyph.map` in the published config, `'invoice' => ['hero' => 'document-text', 'lucide' => 'receipt', 'tabler' => 'receipt']`; `null` says a set has nothing for it.
- What one set calls another's icon, in code: `Glyph::map()->map('hero', 'x-mark', 'lucide')` returns `'x'`.

## Anti-patterns

- do not hand-edit or hand-write files in `resources/views/flux/icon/`; regenerate with `glyph:add --force` or `glyph:status --update`
- do not use `php artisan flux:icon` beside this package: its icons throw when Flux asks for `solid`
- do not delete `.glyph.lock.json`; scanning, migration and status read it to tell generated icons from hand-drawn ones
- do not pass `--allow-dirty` to `glyph:migrate` to get past the git check without the user's consent
- do not pass `--yes` to `glyph:migrate` before the user has seen and accepted the dry run's plan
- do not expect a migration to change the icons Flux draws as inline SVG, like the toast's status icons; it reports them
