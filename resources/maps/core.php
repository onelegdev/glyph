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
| the same thing. `null` says the set has nothing for it, and every row says
| one or the other for every shipped set.
|
| Where a set spells a glyph its own way, the row takes the set's spelling:
| Phosphor's chevrons are `caret`s, Remix's are its small `-s` arrows, and
| Material's are the `keyboard_arrow_` ones, the one family it draws all
| four directions in. Bootstrap draws its bare glyphs twice, inset and
| full-bleed, and the inset ones look shy beside every other set at the same
| size, so its tick, dash, plus, cross and slash are the `-lg` drawings.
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
        'tabler' => 'check',
        'phosphor' => 'check',
        'bootstrap' => 'check-lg',
        'remix' => 'check',
        'material' => 'check',
    ],

    'chevron-down' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'hero' => 'chevron-down',
        'lucide' => 'chevron-down',
        'tabler' => 'chevron-down',
        'phosphor' => 'caret-down',
        'bootstrap' => 'chevron-down',
        'remix' => 'arrow-down-s',
        'material' => 'keyboard_arrow_down',
    ],

    'chevron-left' => [
        'used_by' => ['flux', 'flux-pro'],
        'hero' => 'chevron-left',
        'lucide' => 'chevron-left',
        'tabler' => 'chevron-left',
        'phosphor' => 'caret-left',
        'bootstrap' => 'chevron-left',
        'remix' => 'arrow-left-s',
        'material' => 'keyboard_arrow_left',
    ],

    'chevron-right' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'hero' => 'chevron-right',
        'lucide' => 'chevron-right',
        'tabler' => 'chevron-right',
        'phosphor' => 'caret-right',
        'bootstrap' => 'chevron-right',
        'remix' => 'arrow-right-s',
        'material' => 'keyboard_arrow_right',
    ],

    'chevron-up' => [
        'used_by' => ['flux'],
        'hero' => 'chevron-up',
        'lucide' => 'chevron-up',
        'tabler' => 'chevron-up',
        'phosphor' => 'caret-up',
        'bootstrap' => 'chevron-up',
        'remix' => 'arrow-up-s',
        'material' => 'keyboard_arrow_up',
    ],

    'clipboard' => [
        'used_by' => ['flux', 'flux-pro'],
        'hero' => 'clipboard-document',
        'lucide' => 'clipboard',
        'tabler' => 'clipboard',
        'phosphor' => 'clipboard',
        'bootstrap' => 'clipboard',
        'remix' => 'clipboard',
        'material' => 'content_paste',
    ],

    'clipboard-check' => [
        'used_by' => ['flux', 'flux-pro'],
        'hero' => 'clipboard-document-check',
        'lucide' => 'clipboard-check',
        'tabler' => 'clipboard-check',
        // What a copyable input shows once it has copied. Phosphor and Remix
        // draw no clipboard with a tick, so Flux keeps its own there.
        'phosphor' => null,
        'bootstrap' => 'clipboard-check',
        'remix' => null,
        'material' => 'assignment_turned_in',
    ],

    'close' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'hero' => 'x-mark',
        'lucide' => 'x',
        'tabler' => 'x',
        'phosphor' => 'x',
        'bootstrap' => 'x-lg',
        'remix' => 'close',
        'material' => 'close',
    ],

    'eye' => [
        'used_by' => ['flux', 'starter-kit'],
        'hero' => 'eye',
        'lucide' => 'eye',
        'tabler' => 'eye',
        'phosphor' => 'eye',
        'bootstrap' => 'eye',
        'remix' => 'eye',
        'material' => 'visibility',
    ],

    'eye-off' => [
        'used_by' => ['flux', 'starter-kit'],
        'hero' => 'eye-slash',
        'lucide' => 'eye-off',
        'tabler' => 'eye-off',
        'phosphor' => 'eye-slash',
        'bootstrap' => 'eye-slash',
        'remix' => 'eye-off',
        'material' => 'visibility_off',
    ],

    'globe' => [
        'used_by' => ['flux', 'flux-pro'],
        'hero' => 'globe-alt',
        'lucide' => 'globe',
        'tabler' => 'world',
        'phosphor' => 'globe',
        'bootstrap' => 'globe',
        'remix' => 'global',
        // Material's `globe` is the Earth with its continents. The meridians
        // Heroicons draws are `language`.
        'material' => 'language',
    ],

    'loading' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'class' => 'animate-spin',
        // Flux's own spinner, which every Flux application has. Heroicons
        // draws none.
        'hero' => 'loading',
        'lucide' => 'loader-circle',
        // An arc wherever a set draws one: a spoked dial, like Phosphor's
        // `spinner-gap` or Remix's `loader-2`, strobes rather than turns once
        // it spins. Material's is its own progress indicator.
        'tabler' => 'loader-2',
        'phosphor' => 'circle-notch',
        // Bootstrap's spinners are CSS rather than drawings, so there is no
        // ring to spin, and Flux keeps its own.
        'bootstrap' => null,
        'remix' => 'loader-4',
        'material' => 'progress_activity',
    ],

    'minus' => [
        'used_by' => ['flux', 'flux-pro'],
        'hero' => 'minus',
        'lucide' => 'minus',
        'tabler' => 'minus',
        'phosphor' => 'minus',
        'bootstrap' => 'dash-lg',
        'remix' => 'subtract',
        'material' => 'remove',
    ],

    'search' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'hero' => 'magnifying-glass',
        'lucide' => 'search',
        'tabler' => 'search',
        'phosphor' => 'magnifying-glass',
        'bootstrap' => 'search',
        'remix' => 'search',
        'material' => 'search',
    ],

    'slash' => [
        'used_by' => ['flux'],
        // Between breadcrumbs. Phosphor, Remix and Material draw no bare
        // slash, so Flux keeps its own.
        'hero' => 'slash',
        'lucide' => 'slash',
        'tabler' => 'slash',
        'phosphor' => null,
        'bootstrap' => 'slash-lg',
        'remix' => null,
        'material' => null,
    ],

    'user' => [
        'used_by' => ['flux'],
        'hero' => 'user',
        'lucide' => 'user',
        'tabler' => 'user',
        'phosphor' => 'user',
        'bootstrap' => 'person',
        'remix' => 'user',
        'material' => 'person',
    ],

    'warning' => [
        'used_by' => ['flux'],
        'hero' => 'exclamation-triangle',
        // `triangle-alert` until Lucide 1.x.
        'lucide' => 'triangle-exclamation-point',
        'tabler' => 'alert-triangle',
        'phosphor' => 'warning',
        'bootstrap' => 'exclamation-triangle',
        'remix' => 'alert',
        'material' => 'warning',
    ],

    // Flux Pro, inside its own components.

    'calendar' => [
        'used_by' => ['flux-pro'],
        'hero' => 'calendar',
        'lucide' => 'calendar',
        'tabler' => 'calendar',
        // Phosphor's `calendar` has its days drawn in.
        'phosphor' => 'calendar-blank',
        'bootstrap' => 'calendar',
        'remix' => 'calendar',
        'material' => 'calendar_today',
    ],

    'chevron-up-down' => [
        'used_by' => ['flux-pro', 'starter-kit'],
        'hero' => 'chevron-up-down',
        'lucide' => 'chevrons-up-down',
        'tabler' => 'selector',
        'phosphor' => 'caret-up-down',
        'bootstrap' => 'chevron-expand',
        'remix' => 'expand-up-down',
        'material' => 'unfold_more',
    ],

    'clock' => [
        'used_by' => ['flux-pro'],
        'hero' => 'clock',
        'lucide' => 'clock',
        'tabler' => 'clock',
        'phosphor' => 'clock',
        'bootstrap' => 'clock',
        'remix' => 'time',
        'material' => 'schedule',
    ],

    'eye-dropper' => [
        'used_by' => ['flux-pro'],
        'hero' => 'eye-dropper',
        'lucide' => 'pipette',
        'tabler' => 'color-picker',
        'phosphor' => 'eyedropper',
        'bootstrap' => 'eyedropper',
        // Remix's eyedropper.
        'remix' => 'sip',
        'material' => 'colorize',
    ],

    'file' => [
        'used_by' => ['flux-pro'],
        'hero' => 'document',
        'lucide' => 'file',
        'tabler' => 'file',
        'phosphor' => 'file',
        'bootstrap' => 'file-earmark',
        'remix' => 'file',
        // The blank page. Material's `description` has lines of text on it.
        'material' => 'draft',
    ],

    'plus' => [
        'used_by' => ['flux-pro', 'starter-kit'],
        'hero' => 'plus',
        'lucide' => 'plus',
        'tabler' => 'plus',
        'phosphor' => 'plus',
        'bootstrap' => 'plus-lg',
        'remix' => 'add',
        'material' => 'add',
    ],

    'upload' => [
        'used_by' => ['flux-pro'],
        'hero' => 'cloud-arrow-up',
        'lucide' => 'cloud-upload',
        'tabler' => 'cloud-upload',
        'phosphor' => 'cloud-arrow-up',
        'bootstrap' => 'cloud-arrow-up',
        'remix' => 'upload-cloud',
        'material' => 'cloud_upload',
    ],

    // The Livewire starter kit.

    'book' => [
        'used_by' => ['starter-kit'],
        'hero' => 'book-open',
        // The Livewire kit links its docs with `book-open-text`, the React and
        // Svelte kits with `book-open`.
        'lucide' => ['book-open', 'book-open-text'],
        'tabler' => 'book',
        'phosphor' => 'book-open',
        'bootstrap' => 'book',
        'remix' => 'book-open',
        'material' => 'menu_book',
    ],

    'circle-x' => [
        'used_by' => ['starter-kit'],
        'hero' => 'x-circle',
        'lucide' => 'circle-x',
        'tabler' => 'circle-x',
        'phosphor' => 'x-circle',
        'bootstrap' => 'x-circle',
        'remix' => 'close-circle',
        'material' => 'cancel',
    ],

    'computer' => [
        'used_by' => ['starter-kit'],
        'hero' => 'computer-desktop',
        'lucide' => 'monitor',
        'tabler' => 'device-desktop',
        'phosphor' => 'desktop',
        'bootstrap' => 'display',
        'remix' => 'computer',
        'material' => 'desktop_windows',
    ],

    'copy' => [
        'used_by' => ['starter-kit'],
        'hero' => 'document-duplicate',
        'lucide' => 'copy',
        'tabler' => 'copy',
        'phosphor' => 'copy',
        'bootstrap' => 'copy',
        'remix' => 'file-copy',
        'material' => 'content_copy',
    ],

    'fingerprint' => [
        'used_by' => ['starter-kit'],
        'hero' => 'finger-print',
        // `fingerprint` until Lucide 1.x. The React and Svelte kits draw their
        // passkey prompt with `key-round` instead, which is `key` here.
        'lucide' => 'fingerprint-pattern',
        'tabler' => 'fingerprint',
        'phosphor' => 'fingerprint',
        'bootstrap' => 'fingerprint',
        'remix' => 'fingerprint',
        'material' => 'fingerprint',
    ],

    'folder' => [
        'used_by' => ['starter-kit'],
        'hero' => 'folder',
        // The Livewire kit links its repository with `folder-git-2`, as does
        // the React kit's sidebar. Its header, and a folder anywhere else, is
        // `folder`.
        'lucide' => ['folder', 'folder-git-2'],
        'tabler' => 'folder',
        'phosphor' => 'folder',
        'bootstrap' => 'folder',
        'remix' => 'folder',
        'material' => 'folder',
    ],

    'grid' => [
        'used_by' => ['starter-kit'],
        'hero' => 'squares-2x2',
        'lucide' => 'layout-grid',
        'tabler' => 'layout-grid',
        'phosphor' => 'squares-four',
        'bootstrap' => 'grid',
        // Remix's four squares. Its `layout-grid` is one square cut in four.
        'remix' => 'function',
        'material' => 'grid_view',
    ],

    'home' => [
        'used_by' => ['starter-kit'],
        'hero' => 'home',
        'lucide' => 'house',
        'tabler' => 'home',
        'phosphor' => 'house',
        'bootstrap' => 'house',
        'remix' => 'home',
        'material' => 'home',
    ],

    'info' => [
        'used_by' => ['starter-kit'],
        'hero' => 'information-circle',
        'lucide' => 'info',
        'tabler' => 'info-circle',
        'phosphor' => 'info',
        'bootstrap' => 'info-circle',
        'remix' => 'information',
        'material' => 'info',
    ],

    'key' => [
        'used_by' => ['starter-kit'],
        'hero' => 'key',
        'lucide' => 'key-round',
        'tabler' => 'key',
        'phosphor' => 'key',
        'bootstrap' => 'key',
        'remix' => 'key',
        'material' => 'key',
    ],

    'lock' => [
        'used_by' => ['starter-kit'],
        'hero' => 'lock-closed',
        'lucide' => 'lock-keyhole',
        'tabler' => 'lock',
        'phosphor' => 'lock',
        'bootstrap' => 'lock',
        'remix' => 'lock',
        'material' => 'lock',
    ],

    'log-out' => [
        'used_by' => ['starter-kit'],
        'hero' => 'arrow-right-start-on-rectangle',
        'lucide' => 'log-out',
        'tabler' => 'logout',
        'phosphor' => 'sign-out',
        'bootstrap' => 'box-arrow-right',
        'remix' => 'logout-box-r',
        'material' => 'logout',
    ],

    'mail' => [
        'used_by' => ['starter-kit'],
        'hero' => 'envelope',
        'lucide' => 'mail',
        'tabler' => 'mail',
        'phosphor' => 'envelope',
        'bootstrap' => 'envelope',
        'remix' => 'mail',
        'material' => 'mail',
    ],

    'menu' => [
        'used_by' => ['starter-kit'],
        'hero' => 'bars-2',
        'lucide' => 'menu',
        'tabler' => 'menu',
        'phosphor' => 'list',
        'bootstrap' => 'list',
        'remix' => 'menu',
        'material' => 'menu',
    ],

    'moon' => [
        'used_by' => ['starter-kit'],
        'hero' => 'moon',
        'lucide' => 'moon',
        'tabler' => 'moon',
        'phosphor' => 'moon',
        'bootstrap' => 'moon',
        'remix' => 'moon',
        'material' => 'dark_mode',
    ],

    'qr-code' => [
        'used_by' => ['starter-kit'],
        // The React and Svelte kits draw `scan-line` over the code.
        'hero' => 'qr-code',
        'lucide' => 'qr-code',
        'tabler' => 'qrcode',
        'phosphor' => 'qr-code',
        'bootstrap' => 'qr-code',
        'remix' => 'qr-code',
        'material' => 'qr_code',
    ],

    'refresh' => [
        'used_by' => ['starter-kit'],
        'hero' => 'arrow-path',
        'lucide' => 'refresh-cw',
        'tabler' => 'refresh',
        'phosphor' => 'arrows-clockwise',
        'bootstrap' => 'arrow-repeat',
        'remix' => 'refresh',
        'material' => 'refresh',
    ],

    'settings' => [
        'used_by' => ['starter-kit'],
        'hero' => 'cog',
        'lucide' => 'settings',
        'tabler' => 'settings',
        'phosphor' => 'gear',
        'bootstrap' => 'gear',
        // The cog. Remix's `settings` is a hexagonal nut.
        'remix' => 'settings-3',
        'material' => 'settings',
    ],

    'sun' => [
        'used_by' => ['starter-kit'],
        'hero' => 'sun',
        'lucide' => 'sun',
        'tabler' => 'sun',
        'phosphor' => 'sun',
        'bootstrap' => 'sun',
        'remix' => 'sun',
        'material' => 'light_mode',
    ],

    'trash' => [
        'used_by' => ['starter-kit'],
        'hero' => 'trash',
        // The React and Svelte kits' `trash-2` is `trash` in Lucide 1.x.
        'lucide' => 'trash',
        'tabler' => 'trash',
        'phosphor' => 'trash',
        'bootstrap' => 'trash',
        'remix' => 'delete-bin',
        'material' => 'delete',
    ],

    'user-plus' => [
        'used_by' => ['starter-kit'],
        'hero' => 'user-plus',
        'lucide' => 'user-plus',
        'tabler' => 'user-plus',
        'phosphor' => 'user-plus',
        'bootstrap' => 'person-plus',
        'remix' => 'user-add',
        'material' => 'person_add',
    ],

    'users' => [
        'used_by' => ['starter-kit'],
        'hero' => 'users',
        'lucide' => 'users',
        'tabler' => 'users',
        'phosphor' => 'users',
        'bootstrap' => 'people',
        'remix' => 'group',
        'material' => 'group',
    ],

];
