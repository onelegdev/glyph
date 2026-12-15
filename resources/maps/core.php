<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Icon Map
|--------------------------------------------------------------------------
|
| What each icon is called in each set, keyed by what it stands for.
|
| Every set's names are those of the release `config/icons.php` pins, and the
| tests hold each one to that release's manifest. A name a set has since
| dropped is still found, through the manifest's aliases, but it is not
| written here.
|
| `used_by` says who draws the icon by name without asking: `flux` and
| `flux-pro` inside their own components, `starter-kit` in the Livewire
| starter kit. Those are names a migration has to reach, so every one of them
| has a row. `class` is what the icon needs whichever set draws it.
|
| A list names the icon to draw first and then other names the set uses for
| the same thing. `null` says the set has nothing for it.
|
| Only names, never code: what Flux and Flux Pro draw is read from Flux 2.22
| and Flux Pro 2.22, and what the starter kit draws from its `main`, `teams`,
| `workos` and `workos-teams` branches. Each starter-kit row is checked
| against the React and Svelte kits, which draw the same pages in Lucide;
| where they chose another icon than the one named here, the row says so.
|
*/

return [

    // Flux, inside its own components.

    'check' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'hero' => 'check',
        'lucide' => 'check',
    ],

    'chevron-down' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'hero' => 'chevron-down',
        'lucide' => 'chevron-down',
    ],

    'chevron-left' => [
        'used_by' => ['flux', 'flux-pro'],
        'hero' => 'chevron-left',
        'lucide' => 'chevron-left',
    ],

    'chevron-right' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'hero' => 'chevron-right',
        'lucide' => 'chevron-right',
    ],

    'chevron-up' => [
        'used_by' => ['flux'],
        'hero' => 'chevron-up',
        'lucide' => 'chevron-up',
    ],

    'clipboard' => [
        'used_by' => ['flux', 'flux-pro'],
        'hero' => 'clipboard-document',
        'lucide' => 'clipboard',
    ],

    'clipboard-check' => [
        'used_by' => ['flux', 'flux-pro'],
        'hero' => 'clipboard-document-check',
        'lucide' => 'clipboard-check',
    ],

    'close' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'hero' => 'x-mark',
        'lucide' => 'x',
    ],

    'eye' => [
        'used_by' => ['flux', 'starter-kit'],
        'hero' => 'eye',
        'lucide' => 'eye',
    ],

    'eye-off' => [
        'used_by' => ['flux', 'starter-kit'],
        'hero' => 'eye-slash',
        'lucide' => 'eye-off',
    ],

    'globe' => [
        'used_by' => ['flux', 'flux-pro'],
        'hero' => 'globe-alt',
        'lucide' => 'globe',
    ],

    'loading' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'class' => 'animate-spin',
        // Flux's own spinner, which every Flux application has. Heroicons
        // draws none.
        'hero' => 'loading',
        'lucide' => 'loader-circle',
    ],

    'minus' => [
        'used_by' => ['flux', 'flux-pro'],
        'hero' => 'minus',
        'lucide' => 'minus',
    ],

    'search' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'hero' => 'magnifying-glass',
        'lucide' => 'search',
    ],

    'slash' => [
        'used_by' => ['flux'],
        'hero' => 'slash',
        'lucide' => 'slash',
    ],

    'user' => [
        'used_by' => ['flux'],
        'hero' => 'user',
        'lucide' => 'user',
    ],

    'warning' => [
        'used_by' => ['flux'],
        'hero' => 'exclamation-triangle',
        // `triangle-alert` until Lucide 1.x.
        'lucide' => 'triangle-exclamation-point',
    ],

    // Flux Pro, inside its own components.

    'calendar' => [
        'used_by' => ['flux-pro'],
        'hero' => 'calendar',
        'lucide' => 'calendar',
    ],

    'chevron-up-down' => [
        'used_by' => ['flux-pro', 'starter-kit'],
        'hero' => 'chevron-up-down',
        'lucide' => 'chevrons-up-down',
    ],

    'clock' => [
        'used_by' => ['flux-pro'],
        'hero' => 'clock',
        'lucide' => 'clock',
    ],

    'eye-dropper' => [
        'used_by' => ['flux-pro'],
        'hero' => 'eye-dropper',
        'lucide' => 'pipette',
    ],

    'file' => [
        'used_by' => ['flux-pro'],
        'hero' => 'document',
        'lucide' => 'file',
    ],

    'plus' => [
        'used_by' => ['flux-pro', 'starter-kit'],
        'hero' => 'plus',
        'lucide' => 'plus',
    ],

    'upload' => [
        'used_by' => ['flux-pro'],
        'hero' => 'cloud-arrow-up',
        'lucide' => 'cloud-upload',
    ],

    // The Livewire starter kit.

    'book' => [
        'used_by' => ['starter-kit'],
        'hero' => 'book-open',
        // The Livewire kit links its docs with `book-open-text`, the React and
        // Svelte kits with `book-open`.
        'lucide' => ['book-open', 'book-open-text'],
    ],

    'circle-x' => [
        'used_by' => ['starter-kit'],
        'hero' => 'x-circle',
        'lucide' => 'circle-x',
    ],

    'computer' => [
        'used_by' => ['starter-kit'],
        'hero' => 'computer-desktop',
        'lucide' => 'monitor',
    ],

    'copy' => [
        'used_by' => ['starter-kit'],
        'hero' => 'document-duplicate',
        'lucide' => 'copy',
    ],

    'fingerprint' => [
        'used_by' => ['starter-kit'],
        'hero' => 'finger-print',
        // `fingerprint` until Lucide 1.x. The React and Svelte kits draw their
        // passkey prompt with `key-round` instead, which is `key` here.
        'lucide' => 'fingerprint-pattern',
    ],

    'folder' => [
        'used_by' => ['starter-kit'],
        'hero' => 'folder',
        // The Livewire kit links its repository with `folder-git-2`, as does
        // the React kit's sidebar. Its header, and a folder anywhere else, is
        // `folder`.
        'lucide' => ['folder', 'folder-git-2'],
    ],

    'grid' => [
        'used_by' => ['starter-kit'],
        'hero' => 'squares-2x2',
        'lucide' => 'layout-grid',
    ],

    'home' => [
        'used_by' => ['starter-kit'],
        'hero' => 'home',
        'lucide' => 'house',
    ],

    'info' => [
        'used_by' => ['starter-kit'],
        'hero' => 'information-circle',
        'lucide' => 'info',
    ],

    'key' => [
        'used_by' => ['starter-kit'],
        'hero' => 'key',
        'lucide' => 'key-round',
    ],

    'lock' => [
        'used_by' => ['starter-kit'],
        'hero' => 'lock-closed',
        'lucide' => 'lock-keyhole',
    ],

    'log-out' => [
        'used_by' => ['starter-kit'],
        'hero' => 'arrow-right-start-on-rectangle',
        'lucide' => 'log-out',
    ],

    'mail' => [
        'used_by' => ['starter-kit'],
        'hero' => 'envelope',
        'lucide' => 'mail',
    ],

    'menu' => [
        'used_by' => ['starter-kit'],
        'hero' => 'bars-2',
        'lucide' => 'menu',
    ],

    'moon' => [
        'used_by' => ['starter-kit'],
        'hero' => 'moon',
        'lucide' => 'moon',
    ],

    'qr-code' => [
        'used_by' => ['starter-kit'],
        // The React and Svelte kits draw `scan-line` over the code.
        'hero' => 'qr-code',
        'lucide' => 'qr-code',
    ],

    'refresh' => [
        'used_by' => ['starter-kit'],
        'hero' => 'arrow-path',
        'lucide' => 'refresh-cw',
    ],

    'settings' => [
        'used_by' => ['starter-kit'],
        'hero' => 'cog',
        'lucide' => 'settings',
    ],

    'sun' => [
        'used_by' => ['starter-kit'],
        'hero' => 'sun',
        'lucide' => 'sun',
    ],

    'trash' => [
        'used_by' => ['starter-kit'],
        'hero' => 'trash',
        // The React and Svelte kits' `trash-2` is `trash` in Lucide 1.x.
        'lucide' => 'trash',
    ],

    'user-plus' => [
        'used_by' => ['starter-kit'],
        'hero' => 'user-plus',
        'lucide' => 'user-plus',
    ],

    'users' => [
        'used_by' => ['starter-kit'],
        'hero' => 'users',
        'lucide' => 'users',
    ],

];
