---
title: Introduction
description: Glyph generates Flux icons from seven icon sets at pinned versions, and migrates a Laravel project from one set to another.
---

# Glyph

Glyph gives [Flux](https://fluxui.dev) icons from Heroicons, Lucide, Tabler, Phosphor, Bootstrap Icons, Remix Icon and Material Symbols. It adds single icons, and it can move a whole Laravel project from one set to another, including the icons Flux draws inside its own components.

```bash
php artisan glyph:add lucide.bell
```

```blade
<flux:icon.bell />
<flux:button icon="bell">Notifications</flux:button>
```

::: warning Early development
Commands and config may change before 1.0.
:::

## What you get

- **Seven sets, one command.** `glyph:add` works the same for every set, and you can [add a set of your own](/docs/customizing/icon-sets#add-a-set).
- **Pinned versions.** Sets rename icons between releases. Glyph reads each set at a fixed version, so a name that works today keeps working.
- **All four Flux variants.** Every generated icon answers `outline`, `solid`, `mini` and `micro`, whichever set drew it.
- **Whole-project migrations.** `glyph:migrate` rewrites the names in your views and generates the new icons. It shows its plan before it changes anything.
- **Plain files.** Icons are Blade components in your repository. Nothing is fetched when a page renders.

## How it works

Flux looks for icons in `resources/views/flux/icon` before it looks at its own. Glyph writes one Blade component per icon to that folder. An icon there is available to your views, and it also replaces the icon of the same name inside Flux's components: a file called `x-mark.blade.php` is what closes every Flux modal.

## Where to start

| You want to | Read |
|---|---|
| Install Glyph | [Installation](/docs/getting-started/installation) |
| Add a few icons | [Adding icons](/docs/guides/adding-icons) |
| See which icons a project uses | [Scanning a project](/docs/guides/scanning) |
| Change icon set in a project | [Migrating to another set](/docs/guides/migrating) |
| Look up an option | [Commands](/docs/reference/commands) |

## Words used in these docs

| Word | What it means |
|---|---|
| Set | An icon library, such as `lucide`. The key it has under `sets` in `config/glyph.php` is its name. |
| Pin | The release of a set that Glyph reads. |
| Variant | The form Flux asks an icon for: `outline`, `solid`, `mini` or `micro`. |
| Concept | What an icon stands for, such as `close`. The [icon map](/docs/customizing/icon-map) says what each set calls it. |
| Lockfile | `.glyph.lock.json`, which records the icons Glyph wrote and the release each came from. |
