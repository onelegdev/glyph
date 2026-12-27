---
description: Common problems and messages, and what to do about them.
---

# Troubleshooting

| You see | Do this |
|---|---|
| `not in [lucide]` | The pinned release has no icon by that name. Run `php artisan glyph:add --set=lucide` to search the names it has |
| `exists, kept` | A file with that name exists. Pass `--force` to replace it |
| The old icon still shows | Run `php artisan view:clear`. On a server, deploy the new files first |
| An icon inside a Flux component changed | You added an icon by a name Flux uses. Delete its file from `resources/views/flux/icon`, then run `php artisan glyph:status --update` to tidy the lockfile |
| `Files the migration changes have changes that are not committed` | Commit or stash them. `--allow-dirty` skips the check, but then git can't undo the migration cleanly |
| `Nothing was changed: pass --yes to migrate without a prompt` | The command runs where it can't ask. Add `--yes` |
| `would have to draw both` | Two icons would need the same file name. Give one of them another name in the [map](/docs/customizing/icon-map#add-or-change-a-row) |
| `[glyph.set] is still the package's default` | [Publish the config](/docs/getting-started/installation#choose-your-set) and set it yourself |
| `glyph.set` doesn't change after a migration | Your config is cached. Run `php artisan config:cache` again |
| `No cached copy of [lucide]` | `--offline` needs the whole set, and single icons are downloaded one by one. Run once without it, for example as a [search](/docs/guides/adding-icons#search-a-set) |
| A message that a tag now points at another commit | The set's release was changed after you used it. Check why, then [pin the commit you trust](/docs/customizing/icon-sets#pin-a-commit) |
| No `commit` in the lockfile for a Lucide icon | GitHub's API didn't answer, often because of its rate limit. [Set a token](/docs/reference/configuration#github-token), then add the icon again with `--force` |
| `memory_limit left to unpack it in` | Run the command with more memory: `php -d memory_limit=1G artisan glyph:add …` |

Found a bug? [Open an issue](https://github.com/onelegdev/glyph/issues). Report security problems as the [security policy](https://github.com/onelegdev/glyph/blob/main/.github/SECURITY.md) describes, not in a public issue.
