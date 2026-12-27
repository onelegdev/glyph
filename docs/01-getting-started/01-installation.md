---
description: Requirements, installing Glyph with Composer and choosing your icon set.
---

# Installation

## Requirements

- PHP 8.3 or later, with the `dom`, `libxml`, `phar` and `zlib` extensions
- Laravel 12 or 13
- [Flux](https://fluxui.dev/docs/installation) 2.22 or later, to render the icons

You don't need Node or npm. Glyph downloads the sets itself, also those published on npm.

## Install the package

```bash
composer require onelegdev/glyph
```

Laravel discovers the service provider on its own. Check that the commands work:

```bash
php artisan glyph:sets
```

::: tip Only needed while you develop
The generated icons are ordinary Blade components that need Flux but not Glyph. If you run the `glyph:` commands only locally and in CI, you can install it with `composer require --dev onelegdev/glyph`.
:::

## Choose your set

Glyph reads names without a prefix from Heroicons, the set Flux itself uses. To use another set by default, publish the config:

```bash
php artisan vendor:publish --tag=glyph-config
```

```php title="config/glyph.php"
'set' => 'lucide',
```

This only decides where `glyph:add` looks. It doesn't change the icons your project already has; [`glyph:migrate`](/docs/guides/migrating) does, and it updates this setting for you.

You can skip the config file until you need it. See [configuration](/docs/reference/configuration) for the other settings.

## Commit the icons

Commit everything in `resources/views/flux/icon`, including the hidden `.glyph.lock.json`. Your servers then need no access to npm or GitHub, and Glyph can tell its own icons from those you drew.

## Next steps

- [Add your first icons](/docs/guides/adding-icons).
- [Scan a project](/docs/guides/scanning) that already uses icons.
