---
title: Scanning a project
sidebar_label: Scanning
description: List every icon a project uses, the set it comes from and what draws it.
---

# Scanning a project

`glyph:scan` lists every icon your project names. It changes nothing, so it's a safe first look before a [migration](/docs/guides/migrating):

```bash
php artisan glyph:scan
```

```text
Icons ([glyph.set] is hero)

+----------------+--------+------+-------+--------------+----------+
| Icon           | Set    | Uses | Files | Concept      | Drawn by |
+----------------+--------+------+-------+--------------+----------+
| book-open-text | lucide | 3    | 2     | book         | app      |
| chevron-down   | hero   | 2    | 2     | chevron-down | flux     |
| cog            | hero   | 2    | 2     | settings     | flux     |
+----------------+--------+------+-------+--------------+----------+
```

This is part of the report for Laravel's Livewire starter kit, which mixes Heroicons and Lucide from the start.

## Read the report

| Column | What it tells you |
|---|---|
| Set | The set the icon comes from, or `custom` when no set has the name |
| Uses, Files | How many times the icon is named, and in how many files |
| Concept | The icon's row in the [icon map](/docs/customizing/icon-map). A `-` means the map doesn't know it |
| Drawn by | `app` for a file in your project, `flux` for Flux's own icon, `missing` for neither |

The report has up to three more sections:

- **Dynamic references** are names that an expression or an array chooses. Glyph can't tell for certain what reaches Flux, so it never rewrites them.
- **Drawn by name inside Flux** are icons Flux's components ask for, such as the `x-mark` that closes a modal. An icon file of yours can replace them.
- **Drawn inline by Flux** are drawings written into Flux's components, such as the toast's status icons. No icon file reaches them.

## What it finds

| In your code | Reported as |
|---|---|
| `<flux:icon.x-mark />` | A use |
| `<flux:icon name="x-mark" />` | A use |
| `icon`, `icon:trailing` or `icon:leading` on a Flux component | A use |
| `:icon="'x-mark'"` | A use |
| `:icon="$active ? 'check' : 'x-mark'"` | Dynamic, naming `check` and `x-mark` |
| `:icon="$icon"` | Dynamic, without a name |
| `'icon' => 'home'` in an array | Dynamic, naming `home` |

Blade comments and PHP comments are ignored. So are icons passed to a component that isn't Flux's, such as `<x-card icon="bell">`; only the Flux tag inside that component is seen.

## Choose what to scan

By default the scan covers `resources/views`, `app` and `config`. Change that with [`paths`](/docs/reference/configuration#paths), or for one run with `--path`, which you can repeat:

```bash
php artisan glyph:scan --path=resources/views/pages --path=app/Livewire
```

## Find missing icons

An icon that is `missing` has no file and isn't one of Flux's. Fix it by [adding the icon](/docs/guides/adding-icons) or correcting the name. To catch these in CI, see [continuous integration](/docs/guides/continuous-integration).

## How the set is decided

Glyph uses the first of these that knows the name:

1. The lockfile, for an icon Glyph wrote.
2. The credit in the icon file's header, as `flux:icon` and the starter kit write it.
3. Flux, which has every Heroicon.
4. The lists of names Glyph ships for its seven sets, with your default set first.

A name none of them know is `custom`.
