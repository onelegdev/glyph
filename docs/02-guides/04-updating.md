---
title: Keeping icons up to date
sidebar_label: Updating
description: Compare generated icons with a newer release of their set, and regenerate those that changed.
---

# Keeping icons up to date

Generated icons stay as they are until you update them. To move to a newer release of a set, change its pin and let `glyph:status` show what differs.

## Step 1: Change the pin

In a [published config](/docs/getting-started/installation#choose-your-set), change `version` for a set from npm, or `ref` for one from GitHub:

```php title="config/glyph.php"
'tabler' => [
    'npm' => '@tabler/icons',
    'version' => '3.58.0', // the release to move to
    // ...
],
```

To try a release without changing the config, pass it with `--ref` instead:

```bash
php artisan glyph:status --set=tabler --ref=latest
```

## Step 2: See what changed

```bash
php artisan glyph:status
```

| State | What it means | With `--update` |
|---|---|---|
| Unchanged | The drawing is the same | Nothing happens |
| Redrawn upstream | The set changed the drawing | Regenerated |
| Renamed upstream | The set gave the icon another name | Regenerated, under the name your views use |
| No longer in the set | The release doesn't have the icon | Kept as it is, for you to replace |
| Gone | You deleted the file | Dropped from the lockfile |

An icon with two names, such as `x-mark (x)`, is one a migration wrote under Flux's name. It's compared with the drawing it came from.

## Step 3: Regenerate

```bash
php artisan glyph:status --update
```

Review the result with `git diff` and commit it.

## Icons read from a directory

An icon added with `--from` has no release to compare with, so Glyph skips it unless you name the directory and the set:

```bash
php artisan glyph:status --set=lucide --from=./icons
```

## Updating Glyph itself

A new version of Glyph can pin newer releases of the sets. If you have published the config, your file keeps its own pins: Laravel replaces the whole `sets` array with yours. Compare it with the package's `config/glyph.php` when you update, or [leave `sets` out of your file](/docs/reference/configuration#publish-only-what-you-change) to follow the package.
