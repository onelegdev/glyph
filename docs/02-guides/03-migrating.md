---
title: Migrating to another set
sidebar_label: Migrating
description: Move every icon in a project to another set, including the ones Flux draws itself.
---

# Migrating to another set

`glyph:migrate` moves a project's icons to another set. It rewrites the names in your code, generates the new icons and covers the icons inside Flux's own components. This guide moves a project to Lucide; replace `lucide` with [any other set](/docs/customizing/icon-sets).

## Step 1: Publish the config

Skip this step if you have a `config/glyph.php`.

```bash
php artisan vendor:publish --tag=glyph-config
```

The migration then sets `glyph.set` to the new set. Without the file it can't, and tells you to do it.

## Step 2: Commit your work

The migration refuses to run when the files it would change have uncommitted changes. That way, git shows the migration on its own and can undo it.

## Step 3: Look at the plan

```bash
php artisan glyph:migrate --to=lucide --dry-run
```

`--dry-run` changes nothing. The plan lists each icon and its new name, the icon files to write, and the names to rewrite in each file:

```text
Moving to [lucide]

+------------+------+------------+------+
| Icon       | Set  | Lucide     | Uses |
+------------+------+------------+------+
| arrow-path | hero | refresh-cw | 1    |
| cog        | hero | settings   | 2    |
| home       | hero | house      | 1    |
+------------+------+------------+------+

Rewrites 20 name(s) in 8 file(s), writes 36 icon file(s), removes 0.
```

Look for the sections about guesses, dynamic references and icons the set doesn't have. [What needs your attention](#what-needs-your-attention) explains them.

## Step 4: Migrate

```bash
php artisan glyph:migrate --to=lucide
```

The command shows the plan again and asks before it changes anything. Where there is no prompt, as in a script, pass `--yes`.

If a drawing can't be fetched or a file changed since it was scanned, the command stops before it writes anything.

## Step 5: Review and commit

```bash
git diff
```

Open a few pages and check the icons in place. Then commit the changes together with the new files in `resources/views/flux/icon`.

::: details Undo the migration
Before you commit, restore the changed files and delete the new icons:

```bash
git checkout .
git clean -f resources/views/flux/icon
```

`git checkout` alone leaves the new icon files, and they would still replace Flux's own.
:::

## What changes

| In your project | What happens |
|---|---|
| A name written out, such as `icon="x-mark"` | Becomes the new set's name, `icon="x"`, and that icon is generated |
| A name Flux asks for in its own components, such as `x-mark` | The new set's drawing is written under Flux's name, so Flux uses it |
| An icon Glyph wrote that nothing uses any more | Its file is removed |
| `glyph.set` in a published config | Becomes the new set |

Your project can therefore have the same drawing twice, as `x` for your views and `x-mark` for Flux. That's expected.

## What needs your attention

### Dynamic references

A name chosen by an expression or held in an array isn't rewritten. The plan shows where it is and what to change it to:

```blade
<flux:icon :name="$active ? 'check' : 'x-mark'" />
```

For Lucide, change `'x-mark'` to `'x'` here yourself. The icon is already generated, so the name is all you change.

### Guesses

When the [icon map](/docs/customizing/icon-map) doesn't know an icon but the new set has one of the same name, Glyph calls it a guess and leaves it alone. The same name can mean different things in two sets, so check the drawings first. Then either accept all guesses:

```bash
php artisan glyph:migrate --to=lucide --accept-guesses
```

or add the ones you trust to [the map](/docs/customizing/icon-map#add-or-change-a-row).

### Icons the set doesn't have

These stay as they are, unless Flux has the same icon as a Heroicon. In that case an icon from a third set is rewritten to the Heroicon's name, so that it doesn't go on drawing the set you're leaving. To choose a replacement yourself, [add it to the map](/docs/customizing/icon-map#add-or-change-a-row) and migrate again.

### Your own drawings

An icon file that credits no set is treated as yours. It is never overwritten, and its name is never rewritten.

### Icons Flux draws inline

Some drawings are part of Flux's components rather than icon files, such as the status icons of a toast. They can't be migrated and keep their look.

## Migrate part of a project

| To | Use |
|---|---|
| Move only the icons from one set | `--from=hero` |
| Rewrite only some files | `--path=resources/views/pages` |
| Keep every name and change only the drawings | `--shadow-only` |

`--shadow-only` writes the new set's drawings under the names your project uses already. Nothing in your views changes, but `<flux:icon.cog />` then draws Lucide's `settings`, which can confuse whoever reads the code later.

::: warning
`--path` limits which files are rewritten. The icons inside Flux's components are still replaced, and they're the same across your whole app.
:::

## Go back to Heroicons

```bash
php artisan glyph:migrate --to=hero
```

Flux has every Heroicon itself, so this mostly removes generated files and downloads nothing in the usual case.
