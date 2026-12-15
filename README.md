<div align="center">
    <h1>Icons</h1>
</div>

<p align="center">
    <a href="https://packagist.org/packages/onelegdev/icons"><img src="https://img.shields.io/packagist/v/onelegdev/icons.svg?style=flat-square" alt="Packagist"></a>
    <a href="https://packagist.org/packages/onelegdev/icons"><img src="https://img.shields.io/packagist/php-v/onelegdev/icons.svg?style=flat-square" alt="PHP from Packagist"></a>
    <a href="https://packagist.org/packages/onelegdev/icons"><img src="https://badge.laravel.cloud/badge/onelegdev/icons?style=flat" alt="Laravel versions"></a>
    <a href="https://github.com/onelegdev/icons/actions"><img alt="GitHub Workflow Status (main)" src="https://img.shields.io/github/actions/workflow/status/onelegdev/icons/tests.yml?branch=main&label=Tests&style=flat-square"></a>
    <a href="https://packagist.org/packages/onelegdev/icons"><img src="https://img.shields.io/packagist/dt/onelegdev/icons.svg?style=flat-square" alt="Total Downloads"></a>
</p>

Generate [Flux](https://fluxui.dev) icons from Heroicons, Lucide, Tabler, Phosphor, Bootstrap Icons, Remix Icon or Material Symbols at a pinned version, and migrate every icon in a Laravel project, including the ones Flux draws itself, from one set to another.

> [!NOTE]
> Icons is in early development: its commands and config may change before 1.0.

## Installation

You can install the package via Composer:

```bash
composer require onelegdev/icons
```

### Publishing the Configuration File

```bash
php artisan vendor:publish --tag="icons-config"
```

## Usage

### Adding icons

`icons:add` is `flux:icon` for every set, at a pinned version:

```bash
php artisan icons:add lucide.bell tabler.rocket
```

Each icon is written to `resources/views/flux/icon/{name}.blade.php`, so `lucide.bell` is `<flux:icon.bell />`, `icon="bell"` on a Flux component, and the `bell` Flux draws inside its own components. A name without a prefix is read from the set in `icons.set` (Heroicons unless you change it), or from `--set`.

Every icon answers all four Flux variants: `outline`, `solid`, `mini` and `micro`. A set that draws one style, like Lucide, draws the small variants with a heavier stroke, the way Flux draws Lucide itself, and `solid` never throws. A spinner, like Lucide's `loader-circle`, spins the way Flux's own `loading` does.

Run it without names to search a set:

```bash
php artisan icons:add --set=phosphor
```

| Option | |
| --- | --- |
| `--set=` | The set to read names without a prefix from. |
| `--from=` | A directory of SVGs to read instead of fetching the set. |
| `--ref=` | A version (npm) or ref (GitHub) to read instead of the one the set pins. |
| `--offline` | Read only what is cached, and fail rather than fetch. |
| `--force` | Overwrite icons that already exist. |

Sets are fetched from npm or GitHub, without npm itself, cached in `storage/framework/icons`, and checked against the registry's integrity hash where it states one. What was written, from which set and release, is recorded in `resources/views/flux/icon/.icons.lock.json`.

A set read from GitHub also records the commit its tag pointed at. If the tag is later moved to another commit, `icons:add`, `icons:status` and `icons:migrate` refuse to read it until you pin the commit you trust on the set in `config/icons.php`, with `'commit' => '<40-character sha>'` next to `ref`. A pinned set is always fetched at that commit.

To learn that commit, a set read from GitHub asks GitHub's API, which allows 60 requests an hour without a token. Set `GITHUB_TOKEN` in `.env` (any token, no scopes needed) to raise the limit, on a shared CI runner say. It is sent to `api.github.com` only.

### Sets

```bash
php artisan icons:sets
```

| Set | Source | Pinned |
| --- | --- | --- |
| `hero` | npm `heroicons` | 2.2.0 |
| `lucide` | GitHub `lucide-icons/lucide` | 1.91.0 |
| `tabler` | npm `@tabler/icons` | 3.58.0 |
| `phosphor` | npm `@phosphor-icons/core` | 2.1.1 |
| `bootstrap` | npm `bootstrap-icons` | 1.13.2 |
| `remix` | npm `remixicon` | 4.9.1 |
| `material` | npm `@material-symbols/svg-400` | 0.51.0 |

Publish the config to pin another version or add a set of your own. Each generated icon carries its set's licence notice in a comment.

### Scanning a project

```bash
php artisan icons:scan
```

`icons:scan` reports every icon the project names: the set it is drawn from, how often and in how many files it is used, the concept the map knows it by (which is what a migration needs), and what draws it: an icon file of the application's own, Flux, or nothing at all. It reads the files under `icons.paths` (`resources/views`, `app` and `config`), or those given with `--path`.

It finds `<flux:icon.x-mark />`, `<flux:icon name="x-mark" />`, and `icon`, `icon:trailing` and `icon:leading` on any Flux component, bound to a string or not. A name an expression chooses (`:icon="$active ? 'check' : 'x-mark'"`) or an array holds (`'icon' => 'home'`) is reported apart, as dynamic, since only a person can tell what reaches Flux.

A name's set is read from the lockfile, for an icon this package wrote; from the credit in an icon file's header, the way `flux:icon` and the starter kit write it; from Flux, which draws every Heroicon; and from the sets' manifests, the application's own set first. A name none of them know is `custom`.

The report also lists the icons Flux draws by name inside its own components, like the `x-mark` that closes a modal, and the ones it draws inline, which no icon file reaches. Add `--json` for a report CI can read, and `--fail-on-missing` to exit with a failure when a used icon has no file and is not drawn by Flux.

### Migrating a project

```bash
php artisan icons:migrate --to=lucide --dry-run
php artisan icons:migrate --to=lucide
```

`icons:migrate` moves every icon the project uses to another set, including the ones Flux draws inside its own components:

- Each name written out (`<flux:icon.x-mark />`, `icon="x-mark"`, `:icon="'x-mark'"` and a closing `</flux:icon.x-mark>`) is rewritten to the target set's name for the same icon, `x`, and that icon is generated.
- Each name Flux asks for inside its components, like the `x-mark` that closes a modal, is generated from the target set under the name Flux asks for. Flux reads `resources/views/flux/icon` ahead of its own icons, so its components draw Lucide without being published.
- Icon files this package wrote for names the migration rewrote away are removed, and `icons.set` is set to the target in a published config.

The map says what each icon is called in each set, so `x-mark` becomes `x` and `cog` becomes `settings`. Where it does not say, but the target set draws an icon by the same name, that is a guess, which only `--accept-guesses` migrates. Where the target set has nothing for an icon, but Flux draws the same thing as a Heroicon, the name is rewritten to the Heroicon's, so it does not go on drawing the set the project is leaving. Any other name the target set has nothing for, an icon file that credits no set (somebody's own drawing), and a name an expression or array chooses are left as they are and reported, the last with the name to change it to by hand. Its icon is generated, so changing the name is all it takes.

The plan is shown first, and nothing changes until you confirm it. Without a prompt (`-n`, or in CI) it changes nothing unless `--yes` is given. The files it changes must be committed to git, so `git diff` shows the migration and `git checkout` undoes it; `--allow-dirty` skips that check. Migrating back to Heroicons needs nothing fetched: Flux draws every Heroicon itself, and the files in its way are removed.

| Option | |
| --- | --- |
| `--to=` | The set to migrate to. |
| `--from=` | Migrate only the icons drawn from this set. |
| `--path=*` | A file or directory to migrate instead of `icons.paths`. |
| `--dry-run` | Show the plan, and change nothing. |
| `--shadow-only` | Rewrite no names: draw the target set's icons under the names the project uses. |
| `--accept-guesses` | Migrate names the map does not know to the target set's icon by the same name. |
| `--source=` | A directory of the target set's SVGs to read instead of fetching it. |
| `--ref=` | The version or ref of the target set to read instead of the one it pins. |
| `--offline` | Read only what is cached, and fail rather than fetch. |
| `--allow-dirty` | Migrate even where the files it changes are not committed to git. |
| `-y`, `--yes` | Migrate without asking. Needed where there is no prompt to answer. |

What Flux draws as inline SVG, like the toast's status icons, is reported but cannot be migrated.

### The map

The map names each icon by what it stands for, and says what every set calls it: `close` is `x-mark` in Heroicons, `x` in Lucide, Tabler and Phosphor, `x-lg` in Bootstrap Icons, and `close` in Remix Icon and Material Symbols. It covers every icon Flux, Flux Pro and the Livewire starter kit draw by name, in all seven sets.

A few sets draw nothing for one of them, and there Flux draws its own Heroicon. Moving from Lucide to Bootstrap Icons, the project's `loader-circle` is rewritten to `loading`, and the Lucide spinner an earlier migration drew under `loading` is removed, so Flux's own takes its place:

| Set | Flux draws its own |
| --- | --- |
| Phosphor | `clipboard-document-check` (a copyable input, once copied), `slash` (between breadcrumbs) |
| Bootstrap Icons | `loading`: its spinners are CSS, not drawings |
| Remix Icon | `clipboard-document-check`, `slash` |
| Material Symbols | `slash` |

Names are those of the release each set pins, and a name a set has since dropped is still recognised: Lucide's `trash-2` is `trash` at 1.91.0, and is read as `trash`.

Add rows, or change them, in `icons.map` of a published config. A row for a concept the map has already changes only the sets it names:

```php
'map' => [
    'close' => ['tabler' => 'x'],
    'invoice' => ['hero' => 'document-text', 'lucide' => 'receipt', 'tabler' => 'receipt'],
],
```

`null` says a set has nothing for the concept, which a migration reports rather than guesses at, and where Flux draws the concept's Heroicon, draws that instead. A list names the icon to draw first, then other names the set uses for the same thing.

### Keeping icons up to date

```bash
php artisan icons:status
php artisan icons:status --update
```

`icons:status` compares every icon this package wrote, as the lockfile records it, against the release its set pins now. Bump a pin in your config and run it to see what the new release redraws. An icon is:

- **unchanged**, its drawing the same;
- **redrawn upstream**, which `--update` regenerates;
- **renamed upstream**, which `--update` regenerates from the icon's new name under the name your views already use;
- **no longer in the set**, which is kept as it is, for you to replace;
- **gone**, its file deleted, which `--update` drops from the lockfile.

An icon drawn under another name, like the Lucide `x` a migration writes as `x-mark`, is compared by the drawing it came from. One read from a directory with `--from` records no release, so it is checked only against a directory: pass `--set` and `--from`.

| Option | |
| --- | --- |
| `--set=` | Check only the icons drawn from this set. |
| `--from=` | A directory of SVGs to compare against instead of fetching the set. |
| `--ref=` | A version or ref to compare against instead of the one the set pins. |
| `--offline` | Read only what is cached, and fail rather than fetch. |
| `--update` | Regenerate every icon that was redrawn or renamed upstream. |

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Thank you for considering contributing to Icons! Please review our [contributing guide](.github/CONTRIBUTING.md) to get started.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## Credits

- [Oneleggedswede](https://github.com/onelegdev)
- [All Contributors](../../contributors)

## License

Icons is open-sourced software licensed under the [MIT license](LICENSE.md).
