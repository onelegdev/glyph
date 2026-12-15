<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Onelegdev\Glyph\Scanning\Pattern;
use Onelegdev\Glyph\Scanning\Reference;
use Onelegdev\Glyph\Scanning\Scanner;

/**
 * What the scanner finds in one file: each reference as pattern, name and
 * line, in the order they appear.
 *
 * Every name it reports is checked to sit at its offset, which is what a
 * migration replaces.
 *
 * @return list<array{0: string, 1: string|null, 2: int}>
 */
function scanned(string $source, string $file = 'view.blade.php'): array
{
    $references = (new Scanner(new Filesystem))->references($source, $file);

    foreach ($references as $reference) {
        if ($reference->name !== null) {
            expect(substr($source, $reference->offset, strlen($reference->name)))->toBe($reference->name);
        }
    }

    return array_map(
        fn (Reference $reference): array => [$reference->pattern->value, $reference->name, $reference->line],
        $references,
    );
}

it('reads a name from the component', function () {
    expect(scanned('<flux:icon.x-mark /> <x-flux::icon.check variant="micro" />'))->toBe([
        ['component', 'x-mark', 1],
        ['component', 'check', 1],
    ]);
});

it('reads the closing tag of a component apart from its use', function () {
    expect(scanned('<flux:icon.check class="size-4"></flux:icon.check>'))->toBe([
        ['component', 'check', 1],
        ['closing-tag', 'check', 1],
    ]);
});

it('reads name and icon on flux:icon', function () {
    expect(scanned('<flux:icon name="users" /> <flux:icon icon="envelope" variant="mini" />'))->toBe([
        ['attribute', 'users', 1],
        ['attribute', 'envelope', 1],
    ]);
});

it('reads every spelling of the icon props on any Flux component', function () {
    $source = <<<'BLADE'
        <flux:button icon="plus" icon:trailing="chevron-down">Add</flux:button>
        <flux:input icon-trailing="magnifying-glass" iconLeading="at-symbol" name="email" />
        <flux:navlist.item icon:leading="home" icon-leading="cog" iconTrailing="bell" />
        BLADE;

    expect(scanned($source))->toBe([
        ['attribute', 'plus', 1],
        ['attribute', 'chevron-down', 1],
        ['attribute', 'magnifying-glass', 2],
        ['attribute', 'at-symbol', 2],
        ['attribute', 'home', 3],
        ['attribute', 'cog', 3],
        ['attribute', 'bell', 3],
    ]);
});

it('does not read attributes that only look like icon names', function () {
    // `icon:variant` and `icon:class` style an icon, `name` names an input, and
    // `::icon` reaches the page as `:icon`, for Alpine.
    $source = <<<'BLADE'
        <flux:button icon="trash" icon:variant="outline" icon:class="text-red-500" />
        <flux:input name="email" />
        <flux:button ::icon="selected" />
        <button icon="x-mark"></button>
        <x-button icon="x-mark" />
        BLADE;

    expect(scanned($source))->toBe([
        ['attribute', 'trash', 1],
    ]);
});

it('reads a tag across lines, past values that hold a greater-than sign', function () {
    $source = <<<'BLADE'
        <flux:button
            x-show="count > 0"
            @click="open = ! open"
            wire:click="confirm({{ $passkey['id'] }})"
            @class(['hidden' => $hidden])
            {{ $attributes->except('class') }}
            icon="trash"
        />
        BLADE;

    expect(scanned($source))->toBe([
        ['attribute', 'trash', 7],
    ]);
});

it('reads a bound string as written out', function () {
    expect(scanned(<<<'BLADE'
        <flux:button :icon="'arrow-path'" />
        <flux:icon :name=" 'users' " />
        BLADE))->toBe([
        ['literal', 'arrow-path', 1],
        ['literal', 'users', 2],
    ]);
});

it('reads the names an expression might give, and only those', function () {
    $source = <<<'BLADE'
        <flux:button :icon="$team->role === 'member' ? 'eye' : 'pencil'" />
        <flux:icon icon="{{ $copied ? 'check' : 'document-duplicate' }}" />
        <flux:navlist.item :icon="$item['icon'] ?? 'home'" />
        <flux:button :icon="match ($state) { 'done' => 'check', default => 'clock' }" />
        BLADE;

    expect(scanned($source))->toBe([
        ['expression', 'eye', 1],
        ['expression', 'pencil', 1],
        ['expression', 'check', 2],
        ['expression', 'document-duplicate', 2],
        ['expression', 'home', 3],
        ['expression', 'check', 4],
        ['expression', 'clock', 4],
    ]);
});

it('records an expression that gives no name it can read', function () {
    $source = <<<'BLADE'
        <flux:button :icon="$icon" />
        <flux:navlist.item :$icon />
        <flux:icon :name="'chevron-'.$direction" />
        BLADE;

    $references = (new Scanner(new Filesystem))->references($source, 'view.blade.php');

    expect(array_map(fn (Reference $reference): array => [$reference->name, $reference->expression, $reference->line], $references))->toBe([
        [null, '$icon', 1],
        [null, '$icon', 2],
        [null, "'chevron-'.\$direction", 3],
    ])->and($references[0]->dynamic())->toBeTrue();
});

it('leaves out an icon bound to nothing', function () {
    expect(scanned('<flux:button :icon="null" /> <flux:button :icon:trailing="false" />'))->toBe([]);
});

it('reads icon names out of arrays, as a guess', function () {
    $source = <<<'PHP'
        <?php

        return [
            ['label' => 'Dashboard', 'icon' => 'home', 'route' => 'dashboard'],
            ["label" => "Settings", "icon" => "cog"],
            ['icon:trailing' => 'chevron-down', 'iconTrailing' => 'chevron-right'],
            ['icon' => $icon, 'label' => 'icon'],
        ];
        PHP;

    $references = (new Scanner(new Filesystem))->references($source, 'Navigation.php');

    expect(scanned($source))->toBe([
        ['array', 'home', 4],
        ['array', 'cog', 5],
        ['array', 'chevron-down', 6],
        ['array', 'chevron-right', 6],
    ])->and($references[0]->dynamic())->toBeTrue()
        ->and($references[0]->expression)->toBe("'icon' => 'home'");
});

it('skips Blade comments and still counts their lines', function () {
    $source = <<<'BLADE'
        {{-- <flux:icon.x-mark />
             <flux:button icon="plus" /> --}}
        <flux:icon.check />
        BLADE;

    expect(scanned($source))->toBe([
        ['component', 'check', 3],
    ]);
});

it('skips PHP comments in a PHP file and still counts their lines', function () {
    $source = <<<'PHP'
        <?php

        // ['icon' => 'x-mark'],
        # ['icon' => 'plus'],
        /*
         * Navigation, like 'icon' => 'home'.
         */
        return [
            ['icon' => 'check'], // ['icon' => 'cog']
        ];
        PHP;

    expect(scanned($source, 'config/navigation.php'))->toBe([
        ['array', 'check', 9],
    ]);
});

it('reads what looks like a PHP comment in a view as the view', function () {
    expect(scanned("<a href=\"//example.test\"><flux:icon.check /></a>\n# <flux:icon.plus />"))->toBe([
        ['component', 'check', 1],
        ['component', 'plus', 2],
    ]);
});

it('finds no icon in the config the package ships', function () {
    $config = dirname(__DIR__, 2).'/config/glyph.php';

    expect(scanned((string) file_get_contents($config), $config))->toBe([]);
});

it('scans the PHP files under a directory and records the icon files apart', function () {
    $files = new Filesystem;
    $root = $this->workspace().'/project';

    $files->ensureDirectoryExists($root.'/resources/views/flux/icon');
    $files->ensureDirectoryExists($root.'/resources/views/vendor/mail');
    $files->ensureDirectoryExists($root.'/node_modules/thing');
    $files->ensureDirectoryExists($root.'/storage/framework/views');
    $files->ensureDirectoryExists($root.'/app/Livewire');

    $files->put($root.'/resources/views/dashboard.blade.php', '<flux:icon.home />');
    $files->put($root.'/resources/views/flux/icon/layout-grid.blade.php', '<svg data-flux-icon></svg>');
    $files->put($root.'/resources/views/flux/icon/.glyph.lock.json', '{}');
    $files->put($root.'/resources/views/vendor/mail/button.blade.php', '<flux:icon.envelope />');
    $files->put($root.'/resources/views/notes.md', '<flux:icon.bell />');
    $files->put($root.'/node_modules/thing/view.php', '<flux:icon.bell />');
    $files->put($root.'/storage/framework/views/0a1b2c.php', '<flux:icon.bell />');
    $files->put($root.'/app/Livewire/Search.php', "<?php return '<flux:icon.magnifying-glass />';");

    // The project's root, and a view under it given again: each file once.
    $references = (new Scanner($files))->scan([$root, $root.'/resources/views/dashboard.blade.php'], $root.'/resources/views/flux/icon');

    expect(array_map(fn (Reference $reference): array => [$reference->pattern, $reference->name, substr($reference->file, strlen($root) + 1)], $references))->toBe([
        [Pattern::Component, 'magnifying-glass', 'app/Livewire/Search.php'],
        [Pattern::Component, 'home', 'resources/views/dashboard.blade.php'],
        // Published to be changed, so the project's own.
        [Pattern::Component, 'envelope', 'resources/views/vendor/mail/button.blade.php'],
        [Pattern::File, 'layout-grid', 'resources/views/flux/icon/layout-grid.blade.php'],
    ]);
});
