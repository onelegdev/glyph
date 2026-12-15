<?php

declare(strict_types=1);

use Onelegdev\Icons\Mapping\Concept;
use Onelegdev\Icons\Mapping\IconMap;
use Onelegdev\Icons\Sets\Manifest;

/**
 * A few rows shaped like the package's own.
 *
 * @return array<string, array<string, mixed>>
 */
function someRows(): array
{
    return [
        'close' => ['used_by' => ['flux', 'starter-kit'], 'hero' => 'x-mark', 'lucide' => 'x'],
        'loading' => ['used_by' => ['flux'], 'class' => 'animate-spin', 'hero' => 'loading', 'lucide' => 'loader-circle'],
        'folder' => ['hero' => 'folder', 'lucide' => ['folder', 'folder-git-2'], 'bootstrap' => null],
    ];
}

/**
 * A Lucide manifest that knows `loader-2` as the name `loader-circle` had.
 */
function someLucide(): Manifest
{
    return Manifest::fromJson((string) json_encode([
        'set' => 'lucide',
        'version' => '1.91.0',
        'names' => ['folder', 'folder-git-2', 'loader-circle', 'x'],
        'aliases' => ['loader-2' => 'loader-circle'],
    ]));
}

it('maps an icon to another set through what it stands for', function () {
    $map = IconMap::fromArray(someRows());

    expect($map->map('hero', 'x-mark', 'lucide'))->toBe('x')
        ->and($map->map('lucide', 'x', 'hero'))->toBe('x-mark')
        ->and($map->map('hero', 'x-mark', 'hero'))->toBe('x-mark')
        ->and($map->concept('hero', 'x-mark')?->key)->toBe('close');
});

it('has nothing for a name or a set the map does not mention', function () {
    $map = IconMap::fromArray(someRows());

    expect($map->concept('hero', 'bell'))->toBeNull()
        ->and($map->map('hero', 'bell', 'lucide'))->toBeNull()
        ->and($map->map('hero', 'x-mark', 'tabler'))->toBeNull()
        ->and($map->concept('tabler', 'x'))->toBeNull();
});

it('draws the first of several names and reads every one of them back', function () {
    $map = IconMap::fromArray(someRows());

    expect($map->map('hero', 'folder', 'lucide'))->toBe('folder')
        ->and($map->map('lucide', 'folder-git-2', 'hero'))->toBe('folder')
        ->and($map->map('lucide', 'folder', 'hero'))->toBe('folder')
        ->and($map->get('folder')?->names('lucide'))->toBe(['folder', 'folder-git-2']);
});

it('tells a set that has nothing from a set the row does not mention', function () {
    $folder = IconMap::fromArray(someRows())->get('folder');

    expect($folder?->name('bootstrap'))->toBeNull()
        ->and($folder?->lacks('bootstrap'))->toBeTrue()
        ->and($folder?->lacks('tabler'))->toBeFalse()
        ->and($folder?->names('bootstrap'))->toBe([])
        ->and($folder?->sets())->toBe(['hero', 'lucide', 'bootstrap']);
});

it('reads a name the set has dropped as the icon it became', function () {
    $map = IconMap::fromArray(someRows(), [], ['lucide' => someLucide()]);

    expect($map->map('lucide', 'loader-2', 'hero'))->toBe('loading')
        ->and($map->concept('lucide', 'loader-2')?->key)->toBe('loading')
        ->and($map->concept('lucide', 'spinner'))->toBeNull()
        ->and(IconMap::fromArray(someRows())->concept('lucide', 'loader-2'))->toBeNull();
});

it('reads who draws an icon by name and the classes it needs', function () {
    $map = IconMap::fromArray(someRows());

    expect($map->get('loading'))
        ->toBeInstanceOf(Concept::class)
        ->usedBy->toBe(['flux'])
        ->class->toBe('animate-spin')
        ->and($map->get('loading')?->usedBy('flux'))->toBeTrue()
        ->and($map->get('loading')?->usedBy('flux-pro'))->toBeFalse()
        ->and($map->get('folder'))
        ->usedBy->toBe([])
        ->class->toBeNull()
        ->and(array_keys($map->concepts()))->toBe(['close', 'loading', 'folder'])
        ->and($map->get('bell'))->toBeNull();
});

it('reads classes as Tailwind spells them', function (string $class) {
    expect(IconMap::fromArray(['close' => ['class' => $class, 'hero' => 'x-mark']])->get('close')?->class)->toBe($class);
})->with([
    'variants' => ['animate-spin motion-reduce:animate-none dark:text-white/50'],
    'arbitrary values' => ['[&>path]:stroke-[1.5] w-[calc(100%-2rem)] bg-[#fff]'],
    'container queries' => ['@md:size-6 !important-ish'],
    'quoted content' => ["after:content-['*']"],
]);

it('lets an application change one set of a row and keep the rest', function () {
    $map = IconMap::fromArray(someRows(), [
        'close' => ['lucide' => 'circle-x', 'tabler' => 'x'],
        'invoice' => ['hero' => 'document-text', 'lucide' => 'receipt'],
    ]);

    expect($map->map('hero', 'x-mark', 'lucide'))->toBe('circle-x')
        ->and($map->map('hero', 'x-mark', 'tabler'))->toBe('x')
        ->and($map->concept('lucide', 'x'))->toBeNull()
        ->and($map->get('close')?->usedBy)->toBe(['flux', 'starter-kit'])
        ->and($map->map('hero', 'document-text', 'lucide'))->toBe('receipt');
});

it('lets an application say a set has nothing for a concept', function () {
    $map = IconMap::fromArray(someRows(), ['close' => ['lucide' => null]]);

    expect($map->map('hero', 'x-mark', 'lucide'))->toBeNull()
        ->and($map->get('close')?->lacks('lucide'))->toBeTrue();
});

it('reads no application rows as none', function () {
    expect(IconMap::fromArray(someRows(), null)->concepts())->toHaveCount(3);
});

it('refuses a name that stands for two concepts', function () {
    IconMap::fromArray(someRows(), ['dismiss' => ['hero' => 'x-mark']]);
})->throws(InvalidArgumentException::class, 'The icon map gives [hero] icon [x-mark] to both [close] and [dismiss].');

it('refuses rows it cannot read', function (mixed $rows, mixed $overrides, string $message) {
    expect(fn () => IconMap::fromArray($rows, $overrides))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'rows that are not an array' => ['close', [], 'The icon map is not an array of rows keyed by concept.'],
    'application rows that are not an array' => [[], 'close', '[icons.map] is not an array of rows keyed by concept.'],
    'a row without a concept' => [[['hero' => 'x-mark']], [], 'The icon map has a row without a concept.'],
    'a row that is not an array' => [['close' => 'x-mark'], [], 'Icon map row [close] is not an array'],
    'used_by that is not a list' => [['close' => ['used_by' => 'flux']], [], 'Icon map row [close] has a [used_by] that is not a list of names'],
    'used_by with something not a name' => [['close' => ['used_by' => ['flux', 1]]], [], 'has a [used_by] that is not a list of names'],
    'a class that is not one' => [['close' => ['class' => ['animate-spin']]], [], 'Icon map row [close] has a [class] that is not a list of classes'],
    'an empty class' => [['close' => ['class' => ' ']], [], 'has a [class] that is not a list of classes'],
    'a class that ends its @php block' => [['close' => ['class' => 'x @endphp <?php system(1) ?>']], [], 'Icon map row [close] has the [class]'],
    'a class that ends its @php block alone' => [['close' => ['class' => 'size-4 @endphp']], [], 'or [@endphp]'],
    'a class with a Blade echo' => [['close' => ['class' => '{{ $x }}']], [], 'holds a character no Tailwind class uses'],
    'a class with a backslash' => [['close' => ['class' => 'a\\b']], [], 'holds a character no Tailwind class uses'],
    'a name that is not one' => [['close' => ['hero' => 42]], [], 'Icon map row [close] names [hero] by something that is not an icon name.'],
    'an empty name' => [['close' => ['hero' => '']], [], 'names [hero] by something that is not an icon name'],
    'an empty list of names' => [['close' => ['hero' => []]], [], 'names [hero] by something that is not an icon name'],
    'a list with something not a name' => [['close' => ['lucide' => ['x', null]]], [], 'names [lucide] by something that is not an icon name'],
    'names keyed by something' => [['close' => ['lucide' => ['first' => 'x']]], [], 'names [lucide] by something that is not an icon name'],
    'a name with a space' => [['close' => ['hero' => 'x mark']], [], 'Icon map row [close] names [hero] icon [x mark], which is not an icon name'],
    'a name with a quote' => [['close' => ['hero' => "x-mark' foo"]], [], 'which is not an icon name'],
    'a name that climbs out' => [['close' => ['hero' => '../x-mark']], [], 'which is not an icon name'],
    'a later name in a list' => [['close' => ['lucide' => ['x', 'X']]], [], 'names [lucide] icon [X], which is not an icon name'],
]);
