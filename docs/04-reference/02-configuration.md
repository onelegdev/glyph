---
description: Every setting in config/glyph.php.
---

# Configuration

Publish the config to change it:

```bash
php artisan vendor:publish --tag=glyph-config
```

| Key | Default | What it does |
|---|---|---|
| `set` | `'hero'` | The set that names without a prefix are read from. `glyph:migrate` updates it |
| `target` | `'flux'` | What icons are generated as. `flux` is the only target |
| `path` | `resources/views/flux/icon` | [Where icons are written](#path) |
| `cache` | `storage/framework/glyph` | [Where downloaded sets are kept](#cache) |
| `github_token` | `env('GITHUB_TOKEN')` | [A token for GitHub's API](#github-token) |
| `paths` | `resources/views`, `app` and `config` | [What is scanned](#paths) |
| `sets` | The seven sets | [The icon sets](/docs/customizing/icon-sets) and their versions |
| `map` | `[]` | [Your additions to the icon map](/docs/customizing/icon-map#add-or-change-a-row) |

## Publish only what you change

Keys you remove from the published file fall back to the package's. If you only want another default set, this is a complete config:

```php title="config/glyph.php"
<?php

return [
    'set' => 'lucide',
];
```

The sets then follow the versions the package pins. This works per top-level key: a `sets` array in your file replaces the package's, so it must hold every set you use.

## path

Flux looks for icons in `resources/views/flux/icon`, so leave this as it is unless you've set Flux up to look elsewhere. The lockfile is kept in the same folder.

## cache

Each release of a set is downloaded once and then read from here. It's used only by the `glyph:` commands, never when a page renders. The folder ignores itself in git, and you can delete it at any time.

## GitHub token

Glyph asks GitHub's API which commit a tag points at. Without a token the API allows 60 requests an hour from one address. Over the limit your icons are still written, but without the commit, so Glyph can't tell if the tag is moved later. Set a token in `.env` to raise the limit:

```ini title=".env"
GITHUB_TOKEN=your-token
```

Any token works, with no scopes. It's sent to `api.github.com` only.

## paths

The files and folders that `glyph:scan` and `glyph:migrate` look in. Add folders if you keep views elsewhere, such as in modules:

```php title="config/glyph.php"
'paths' => [
    resource_path('views'),
    app_path(),
    config_path(),
    base_path('modules'),
],
```

Glyph reads the `.php` files, Blade views included. It skips `vendor`, `node_modules`, `storage` and `bootstrap/cache` when they are at the top of a folder listed here.
