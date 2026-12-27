---
description: Fail a build on missing icons, read the scan as JSON and avoid GitHub's rate limit.
---

# Continuous integration

The generated icons are in your repository, so a build needs no Glyph command to render them. These are useful checks.

## Fail on missing icons

```bash
php artisan glyph:scan --fail-on-missing
```

The command exits with a failure when your code names an icon that has no file and isn't one of Flux's. It downloads nothing.

::: note
Names found in expressions and arrays count too. If an array holds an `'icon'` that never reaches Flux, limit the scan with [`paths`](/docs/reference/configuration#paths) or `--path`.
:::

## Read the scan as JSON

```bash
php artisan glyph:scan --json
```

The report is an object with these keys:

| Key | What it holds |
|---|---|
| `set` | Your default set |
| `icons` | Each icon with `name`, `set`, `concept`, `drawn_by`, `uses`, `dynamic`, `files` and its `references` |
| `dynamic` | Names chosen by an expression or array, with `file`, `line`, `expression` and `names` |
| `flux` | Icons Flux's components ask for by name |
| `inline` | Drawings no icon file reaches |

For example, to list every icon that isn't from Lucide:

```bash
php artisan glyph:scan --json | jq -r '.icons[] | select(.set != "lucide") | .name'
```

`--json` combines with `--fail-on-missing`.

## Check for redrawn icons

`glyph:status` reports what a new release changes, but it doesn't fail a build for it. It exits with a failure only when a set couldn't be checked, for example when a download failed.

## Avoid GitHub's rate limit

Lucide is read from GitHub, whose API allows 60 requests an hour without a token. Shared CI runners can use that up, and Glyph then can't check that a release's tag still points at the same commit. Any token works, with no scopes:

```yaml title=".github/workflows/icons.yml"
- run: php artisan glyph:status
  env:
    GITHUB_TOKEN: ${{ github.token }}
```

Glyph sends the token to `api.github.com` only.
