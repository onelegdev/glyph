---
description: How Glyph knows what an icon is called in another set, and how to change it.
---

# Icon map

The map says what each icon is called in each set. Rows are named after what the icon stands for, its concept:

| Concept | Heroicons | Lucide | Bootstrap Icons | Material Symbols |
|---|---|---|---|---|
| `close` | `x-mark` | `x` | `x-lg` | `close` |
| `settings` | `cog` | `settings` | `gear` | `settings` |

It covers every icon that Flux, Flux Pro and Laravel's Livewire starter kit use by name, in all seven sets. [`glyph:migrate`](/docs/guides/migrating) uses it to rename icons, and [`glyph:scan`](/docs/guides/scanning) shows each icon's concept.

Other icons in your project aren't in the map until you add them.

## Add or change a row

Rows in `map` of a [published config](/docs/getting-started/installation#choose-your-set) are added to the package's own:

```php title="config/glyph.php"
'map' => [
    'invoice' => ['hero' => 'document-text', 'lucide' => 'receipt', 'tabler' => 'receipt'],
    'settings' => ['tabler' => 'adjustments'],
],
```

- `invoice` is new. Name the sets you migrate between; you don't need all seven.
- `settings` exists already, so only its Tabler name changes.

A cell can be:

| Value | What it means |
|---|---|
| `'receipt'` | The set's name for the icon |
| `['receipt', 'receipt-text']` | The name to use first, then other names that mean the same |
| `null` | The set has no such icon. Glyph reports it instead of guessing |

A name can belong to only one concept per set. If two rows claim it, the commands stop and name both.

Add `class` to a row for classes the icon needs in every set, such as `'class' => 'animate-spin'` for a spinner.

## Old names

Sets rename icons. Glyph knows the names Lucide's icons used to have, so `trash-2` is still recognised as `trash`. You don't need rows for them.

## Icons a set doesn't have

A few sets have nothing for an icon that Flux uses. There, Flux keeps its own Heroicon:

| Set | Flux keeps its own |
|---|---|
| Phosphor | `clipboard-document-check` (a copyable input, once copied), `slash` (between breadcrumbs) |
| Bootstrap Icons | `loading`, because Bootstrap's spinners are CSS |
| Remix Icon | `clipboard-document-check`, `slash` |
| Material Symbols | `slash` |

To use another icon there, name it in your own `map`.

## Read the map from code

```php
use Onelegdev\Glyph\Facades\Glyph;

Glyph::map()->map('hero', 'x-mark', 'lucide');      // 'x'
Glyph::map()->concept('hero', 'x-mark')?->key;      // 'close'
Glyph::sets()['lucide']->version;                   // '1.91.0'
```

`map()` returns `null` when the map doesn't know the icon or the other set has nothing for it.
