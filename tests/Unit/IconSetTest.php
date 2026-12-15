<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Onelegdev\Glyph\Sets\IconSet;
use Onelegdev\Glyph\Sources\DirectorySource;

/**
 * A set with Heroicons' layout, read from a directory rather than fetched.
 *
 * @param  array<string, mixed>  $overrides
 */
function heroSet(array $overrides = []): IconSet
{
    return IconSet::fromArray('hero', [
        'npm' => 'heroicons',
        'version' => '2.2.0',
        'notice' => 'Heroicons (https://heroicons.com), MIT licensed.',
        'styles' => [
            'outline' => [24 => '24/outline/{name}.svg'],
            'solid' => [
                16 => '16/solid/{name}.svg',
                24 => '24/solid/{name}.svg',
                20 => '20/solid/{name}.svg',
            ],
        ],
        ...$overrides,
    ]);
}

it('reads every set the package ships', function () {
    $sets = config('glyph.sets');

    foreach ($sets as $name => $definition) {
        expect(IconSet::fromArray($name, $definition))->toBeInstanceOf(IconSet::class);
    }

    expect(array_keys($sets))->toBe(['hero', 'lucide', 'tabler', 'phosphor', 'bootstrap', 'remix', 'material']);
});

it('reads where a set comes from and the release it is pinned to', function () {
    $hero = IconSet::fromArray('hero', config('glyph.sets.hero'));
    $lucide = IconSet::fromArray('lucide', config('glyph.sets.lucide'));

    expect($hero)
        ->npm->toBe('heroicons')
        ->repo->toBeNull()
        ->version->toBe('2.2.0')
        ->path->toBe('')
        ->notice->toBe('Heroicons (https://heroicons.com), MIT licensed.');

    expect($lucide)
        ->npm->toBeNull()
        ->repo->toBe('lucide-icons/lucide')
        ->version->toBe('1.91.0')
        ->path->toBe('icons')
        ->commit->toBeNull();
});

it('reads the commit a repository set pins its ref to', function () {
    $set = IconSet::fromArray('lucide', [...config('glyph.sets.lucide'), 'commit' => str_repeat('ab', 20)]);

    expect($set->commit)->toBe(str_repeat('ab', 20));
});

it('lists the sizes a style is drawn at, largest first', function () {
    $set = heroSet();

    expect($set->styles())->toBe(['outline', 'solid'])
        ->and($set->sizes('solid'))->toBe([24, 20, 16])
        ->and($set->sizes('outline'))->toBe([24])
        ->and($set->sizes('filled'))->toBe([]);
});

it('resolves a cell the set draws to its own size', function () {
    $set = heroSet();

    expect($set->drawnAt('solid', 20))->toBe(20)
        ->and($set->paths('solid', 20, 'bell'))->toBe(['20/solid/bell.svg']);
});

it('borrows the largest drawing a style has for a size it does not draw', function () {
    $set = heroSet();

    expect($set->draws('outline', 16))->toBeFalse()
        ->and($set->drawnAt('outline', 16))->toBe(24)
        ->and($set->paths('outline', 16, 'bell'))->toBe(['24/outline/bell.svg']);
});

it('has nothing for a style the set does not draw', function () {
    $set = IconSet::fromArray('lucide', config('glyph.sets.lucide'));

    expect($set->drawnAt('solid', 24))->toBeNull()
        ->and($set->paths('solid', 24, 'bell'))->toBe([]);
});

it('offers every spelling of a cell, in the order declared', function () {
    $set = IconSet::fromArray('bootstrap', config('glyph.sets.bootstrap'));

    expect($set->paths('solid', 24, 'person-x'))->toBe(['person-x-fill.svg', 'person-fill-x.svg']);
});

it('skips a split spelling for a name with nothing to split', function () {
    $set = IconSet::fromArray('bootstrap', config('glyph.sets.bootstrap'));

    expect($set->paths('solid', 24, 'bell'))->toBe(['bell-fill.svg']);
});

it('derives the directories to list from the patterns', function () {
    expect(heroSet()->directories())->toBe(['24/outline', '24/solid', '20/solid', '16/solid'])
        ->and(IconSet::fromArray('lucide', config('glyph.sets.lucide'))->directories())->toBe(['']);
});

it('reads a listed file back through the pattern that named it', function () {
    $phosphor = IconSet::fromArray('phosphor', config('glyph.sets.phosphor'));
    $bootstrap = IconSet::fromArray('bootstrap', config('glyph.sets.bootstrap'));

    expect($phosphor->nameFor('fill', 'heart-fill'))->toBe('heart')
        ->and($phosphor->nameFor('regular', 'heart'))->toBe('heart')
        ->and($phosphor->nameFor('duotone', 'heart'))->toBeNull()
        ->and($bootstrap->nameFor('', 'heart-fill'))->toBe('heart')
        ->and($bootstrap->nameFor('', 'person-fill-x'))->toBe('person-x')
        ->and($bootstrap->nameFor('', 'person-x'))->toBe('person-x');
});

it('lists the names a set draws from a source', function () {
    $set = heroSet();

    expect($set->names(new DirectorySource(new Filesystem, fixture('sets/hero'))))
        ->toBe(['bell', 'check', 'x-mark']);
});

it('lists a name that looks like a number as a name', function () {
    $directory = sys_get_temp_dir().'/onelegdev-icons-numbers-'.bin2hex(random_bytes(4));

    mkdir($directory);
    file_put_contents($directory.'/123.svg', '<svg></svg>');
    file_put_contents($directory.'/0-circle.svg', '<svg></svg>');

    $set = IconSet::fromArray('bootstrap', config('glyph.sets.bootstrap'));

    try {
        expect($set->names(new DirectorySource(new Filesystem, $directory)))->toBe(['0-circle', '123']);
    } finally {
        (new Filesystem)->deleteDirectory($directory);
    }
});

it('trims the path a set is read from', function () {
    expect(heroSet(['path' => '/optimized/'])->path)->toBe('optimized');
});

it('refuses a set it cannot read', function (mixed $definition, string $message) {
    expect(fn () => IconSet::fromArray('broken', $definition))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'not an array' => ['heroicons', 'is not an array'],
    'no styles' => [['styles' => []], 'needs at least one style'],
    'a style that is not outline or solid' => [['styles' => ['duotone' => [24 => '{name}.svg']]], 'declares the style [duotone]'],
    'a style with no drawings' => [['styles' => ['outline' => []]], 'without any drawings'],
    'a size that is not pixels' => [['styles' => ['outline' => ['base' => '{name}.svg']]], 'not a size in pixels'],
    'an empty pattern' => [['styles' => ['outline' => [24 => '']]], 'a drawing without a path'],
    'an empty list of patterns' => [['styles' => ['outline' => [24 => []]]], 'a drawing without a path'],
    'half a split' => [['styles' => ['solid' => [24 => '{head}-fill.svg']]], 'only half of the split'],
    'the name twice' => [['styles' => ['solid' => [24 => '{head}-{name}-{tail}.svg']]], 'places the name twice'],
    'no name at all' => [['styles' => ['outline' => [24 => 'bell.svg']]], 'does not place the name'],
    'both npm and a repo' => [['npm' => 'heroicons', 'version' => '2.2.0', 'repo' => 'tailwindlabs/heroicons', 'ref' => 'v2.2.0', 'styles' => ['outline' => [24 => '{name}.svg']]], 'both an [npm] package and a [repo]'],
    'npm without a version' => [['npm' => 'heroicons', 'styles' => ['outline' => [24 => '{name}.svg']]], 'without a [version]'],
    'a repo without a ref' => [['repo' => 'lucide-icons/lucide', 'styles' => ['outline' => [24 => '{name}.svg']]], 'without a [ref]'],
    'a flatten that is not a boolean' => [['flatten' => 'yes', 'styles' => ['outline' => [24 => '{name}.svg']]], 'not true or false'],
    'a path that is not a name' => [['path' => ['icons'], 'styles' => ['outline' => [24 => '{name}.svg']]], 'has a [path] that is not a name'],
    'aliases that are not a path' => [['aliases' => true, 'styles' => ['outline' => [24 => '{name}.svg']]], 'has a [aliases] that is not a name'],
    'a commit without a repo' => [['npm' => 'heroicons', 'version' => '2.2.0', 'commit' => str_repeat('a', 40), 'styles' => ['outline' => [24 => '{name}.svg']]], 'pins a [commit] without a [repo]'],
    'a commit that is not a full sha' => [['repo' => 'lucide-icons/lucide', 'ref' => '1.91.0', 'commit' => 'abc123', 'styles' => ['outline' => [24 => '{name}.svg']]], 'not a full commit SHA'],
    'a notice that ends its Blade comment' => [['notice' => 'MIT --}}<?php system(1) ?>', 'styles' => ['outline' => [24 => '{name}.svg']]], 'has a [notice] holding [--}}]'],
    'a notice with a Blade echo' => [['notice' => 'MIT {{ $secret }}', 'styles' => ['outline' => [24 => '{name}.svg']]], 'has a [notice] holding'],
    'a notice with a directive' => [['notice' => 'MIT @php system(1) @endphp', 'styles' => ['outline' => [24 => '{name}.svg']]], 'has a [notice] holding'],
    'aliases that do not place the name' => [['aliases' => 'aliases.json', 'styles' => ['outline' => [24 => '{name}.svg']]], 'reads its aliases from [aliases.json], which does not place the name'],
]);

it('reads where a set records the names its icons used to have', function () {
    expect(IconSet::fromArray('lucide', config('glyph.sets.lucide'))->aliases)->toBe('{name}.json')
        ->and(heroSet()->aliases)->toBeNull();
});

it('reads a set with no upstream, for --from', function () {
    $set = IconSet::fromArray('drawn', ['styles' => ['outline' => [24 => '{name}.svg']]]);

    expect($set->npm)->toBeNull()
        ->and($set->repo)->toBeNull()
        ->and($set->version)->toBeNull()
        ->and($set->notice)->toBe('');
});
