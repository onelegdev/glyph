<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Onelegdev\Icons\Sets\IconSet;
use Onelegdev\Icons\Sets\Manifest;
use Onelegdev\Icons\Sources\DirectorySource;

/**
 * A flat set that keeps its aliases the way Lucide does, read from files this
 * test writes, removed once the test is done.
 *
 * @param  array<string, string>  $files
 */
function setOfFiles(array $files): DirectorySource
{
    $directory = sys_get_temp_dir().'/onelegdev-icons-manifest-'.bin2hex(random_bytes(8));

    mkdir($directory);

    foreach ($files as $name => $contents) {
        file_put_contents($directory.'/'.$name, $contents);
    }

    test()->beforeApplicationDestroyed(fn () => (new Filesystem)->deleteDirectory($directory));

    return new DirectorySource(new Filesystem, $directory);
}

/**
 * The aliases file of one icon, as Lucide writes it.
 *
 * @param  list<mixed>  $aliases
 */
function aliasesFile(array $aliases): string
{
    return (string) json_encode(['$schema' => '../icon.schema.json', 'tags' => [], 'aliases' => $aliases]);
}

/**
 * One of the shipped sets, as configured.
 */
function shippedSet(string $name): IconSet
{
    return IconSet::fromArray($name, config("icons.sets.{$name}"));
}

it('reads every name a set draws and the names they used to have', function () {
    $manifest = Manifest::from(shippedSet('lucide'), new DirectorySource(new Filesystem, fixture('sets/lucide')));

    expect($manifest)
        ->set->toBe('lucide')
        ->version->toBeNull()
        ->and($manifest->names())->toBe(['bell', 'check', 'loader-circle', 'x'])
        ->and($manifest->aliases())->toBe(['loader-2' => 'loader-circle']);
});

it('reads no aliases from a set that records none', function () {
    $manifest = Manifest::from(shippedSet('hero'), new DirectorySource(new Filesystem, fixture('sets/hero')));

    expect($manifest->names())->toBe(['bell', 'check', 'x-mark'])
        ->and($manifest->aliases())->toBe([]);
});

it('reads a name the set has dropped as the icon it became', function () {
    $manifest = Manifest::from(shippedSet('lucide'), new DirectorySource(new Filesystem, fixture('sets/lucide')));

    expect($manifest->resolve('loader-2'))->toBe('loader-circle')
        ->and($manifest->resolve('loader-circle'))->toBe('loader-circle')
        ->and($manifest->resolve('spinner'))->toBeNull()
        ->and($manifest->has('loader-circle'))->toBeTrue()
        ->and($manifest->has('loader-2'))->toBeFalse();
});

it('reads an alias written as a name or as an object with one', function () {
    $source = setOfFiles([
        'trash.svg' => '<svg></svg>',
        'trash.json' => aliasesFile([['name' => 'trash-2', 'deprecated' => true], 'bin']),
    ]);

    expect(Manifest::from(shippedSet('lucide'), $source)->aliases())->toBe(['bin' => 'trash', 'trash-2' => 'trash']);
});

it('leaves out an alias that a drawing is named, or that two icons claim', function () {
    $source = setOfFiles([
        'house.svg' => '<svg></svg>',
        'house.json' => aliasesFile([['name' => 'home'], ['name' => 'building'], ['name' => 'house']]),
        'home.svg' => '<svg></svg>',
        'castle.svg' => '<svg></svg>',
        'castle.json' => aliasesFile([['name' => 'building']]),
    ]);

    expect(Manifest::from(shippedSet('lucide'), $source)->aliases())->toBe([]);
});

it('reads an icon whose aliases file is missing or unreadable as having none', function () {
    $source = setOfFiles([
        'bell.svg' => '<svg></svg>',
        'check.svg' => '<svg></svg>',
        'check.json' => '{"aliases": "check-mark"',
        'x.svg' => '<svg></svg>',
        'x.json' => (string) json_encode(['aliases' => [['deprecated' => true], 42, '']]),
    ]);

    $manifest = Manifest::from(shippedSet('lucide'), $source);

    expect($manifest->names())->toBe(['bell', 'check', 'x'])
        ->and($manifest->aliases())->toBe([]);
});

it('writes one name a line and reads it back as it was', function () {
    $source = setOfFiles([
        '123.svg' => '<svg></svg>',
        'trash.svg' => '<svg></svg>',
        'trash.json' => aliasesFile([['name' => '456']]),
    ]);

    $json = Manifest::from(shippedSet('lucide'), $source)->toJson();
    $read = Manifest::fromJson($json);

    expect($json)->toBe(<<<'JSON'
        {
            "set": "lucide",
            "version": null,
            "names": [
                "123",
                "trash"
            ],
            "aliases": {
                "456": "trash"
            }
        }

        JSON)
        ->and($read->names())->toBe(['123', 'trash'])
        ->and($read->aliases())->toBe(['456' => 'trash'])
        ->and($read->has('123'))->toBeTrue()
        ->and($read->resolve('456'))->toBe('trash');
});

it('writes a set without aliases as an empty object', function () {
    $json = Manifest::from(shippedSet('hero'), new DirectorySource(new Filesystem, fixture('sets/hero')))->toJson();

    expect($json)->toContain('"aliases": {}');
});

it('refuses JSON that is not a manifest', function (string $json) {
    Manifest::fromJson($json);
})->throws(InvalidArgumentException::class, 'An icon manifest is a JSON object with a [set] and a list of [names].')->with([
    'not JSON' => ['{"set": "lucide"'],
    'no set' => ['{"names": []}'],
    'no names' => ['{"set": "lucide"}'],
]);
