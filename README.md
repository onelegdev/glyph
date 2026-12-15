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
> Icons is in early development. `icons:add`, `icons:sets` and `icons:scan` work today; migrating a project comes next.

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

Every icon answers all four Flux variants: `outline`, `solid`, `mini` and `micro`. A set that draws one style, like Lucide, draws the small variants with a heavier stroke, the way Flux draws Lucide itself, and `solid` never throws.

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

`icons:scan` reports every icon the project names: the set it is drawn from, how often and in how many files it is used, the concept the map knows it by (which is what a migration needs), and what draws it: an icon file of the application's own, Flux, or nothing at all. It reads the files under `icons.paths` (`resources/views` and `app`), or those given with `--path`.

It finds `<flux:icon.x-mark />`, `<flux:icon name="x-mark" />`, and `icon`, `icon:trailing` and `icon:leading` on any Flux component, bound to a string or not. A name an expression chooses (`:icon="$active ? 'check' : 'x-mark'"`) or an array holds (`'icon' => 'home'`) is reported apart, as dynamic, since only a person can tell what reaches Flux.

A name's set is read from the lockfile, for an icon this package wrote; from the credit in an icon file's header, the way `flux:icon` and the starter kit write it; from Flux, which draws every Heroicon; and from the sets' manifests, the application's own set first. A name none of them know is `custom`.

The report also lists the icons Flux draws by name inside its own components, like the `x-mark` that closes a modal, and the ones it draws inline, which no icon file reaches. Add `--json` for a report CI can read.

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
