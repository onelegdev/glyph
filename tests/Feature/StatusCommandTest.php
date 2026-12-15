<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->icons = $this->workspace().'/views/flux/icon';
});

/**
 * A set read from npm, with a release of these drawings for each version, and
 * the registry faked to serve them. The set is pinned to the first.
 *
 * @param  array<string, array<string, string>>  $releases  The drawings of each version, by name.
 */
function releasedSet(array $releases): void
{
    $versions = [];
    $responses = [];

    foreach ($releases as $version => $drawings) {
        $files = [];

        foreach ($drawings as $name => $path) {
            $files["icons/{$name}.svg"] = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="'.$path.'"/></svg>';
        }

        $tarball = tarball($files);

        $versions[$version] = ['dist' => [
            'tarball' => "https://registry.npmjs.org/@acme/icons/-/icons-{$version}.tgz",
            'integrity' => 'sha512-'.base64_encode(hash('sha512', $tarball, true)),
        ]];

        $responses["registry.npmjs.org/@acme/icons/-/icons-{$version}.tgz"] = Http::response($tarball);
    }

    Http::fake([
        'registry.npmjs.org/@acme%2ficons' => Http::response(['dist-tags' => ['latest' => array_key_last($releases)], 'versions' => $versions]),
        ...$responses,
    ]);

    config(['glyph.sets.acme' => [
        'npm' => '@acme/icons',
        'version' => (string) array_key_first($releases),
        'path' => 'icons',
        'notice' => 'Acme Icons (https://icons.acme.test), MIT licensed.',
        'styles' => ['outline' => [24 => '{name}.svg']],
    ]]);
}

/**
 * Move a generated icon to another name, the way a migration draws a set's
 * icon under the name Flux asks for.
 */
function renameGenerated(string $from, string $to): void
{
    $files = new Filesystem;
    $directory = config('glyph.path');

    $files->move("{$directory}/{$from}.blade.php", "{$directory}/{$to}.blade.php");

    $lock = json_decode($files->get("{$directory}/.glyph.lock.json"), true);
    $lock[$to] = ['set' => $lock[$from]['set'], 'name' => $from, ...array_diff_key($lock[$from], ['set' => true])];
    unset($lock[$from]);

    $files->put("{$directory}/.glyph.lock.json", json_encode($lock));
}

/**
 * What the lockfile says, decoded.
 *
 * @return array<string, mixed>
 */
function recorded(): array
{
    return (array) json_decode((string) file_get_contents(config('glyph.path').'/.glyph.lock.json'), true);
}

it('says when nothing has been generated', function () {
    $this->artisan('glyph:status')
        ->expectsOutputToContain('No icons have been generated into '.$this->icons.'.')
        ->assertSuccessful();
});

it('reports every icon level with the release its set pins', function () {
    releasedSet(['1.0.0' => ['bell' => 'M1 1', 'x' => 'M2 2']]);

    $this->artisan('glyph:add', ['icons' => ['acme.bell', 'acme.x']])->assertSuccessful();

    $this->artisan('glyph:status')
        ->expectsOutputToContain('against 1.0.0')
        ->expectsOutputToContain('unchanged')
        ->expectsOutputToContain('Every generated icon is level with the set it came from.')
        ->doesntExpectOutputToContain('redrawn')
        ->assertSuccessful();
});

it('says which icons a new release redraws, and regenerates them with --update', function () {
    releasedSet([
        '1.0.0' => ['bell' => 'M1 1', 'x' => 'M2 2'],
        '1.1.0' => ['bell' => 'M9 9', 'x' => 'M2 2'],
    ]);

    $this->artisan('glyph:add', ['icons' => ['acme.bell', 'acme.x']])->assertSuccessful();

    config(['glyph.sets.acme.version' => '1.1.0']);

    $this->artisan('glyph:status')
        ->expectsOutputToContain('against 1.1.0')
        ->expectsOutputToContain('redrawn upstream')
        ->expectsOutputToContain('1 icon(s) changed upstream. Run this again with --update')
        ->assertSuccessful();

    expect(file_get_contents($this->icons.'/bell.blade.php'))->toContain('M1 1');

    $this->artisan('glyph:status', ['--update' => true])
        ->expectsOutputToContain('redrawn upstream, regenerated')
        ->expectsOutputToContain('1 icon(s) regenerated in '.$this->icons.'.')
        ->assertSuccessful();

    expect(file_get_contents($this->icons.'/bell.blade.php'))->toContain('M9 9')->not->toContain('M1 1')
        ->and(recorded()['bell']['version'])->toBe('1.1.0')
        // Not redrawn, so still what it was read from.
        ->and(recorded()['x']['version'])->toBe('1.0.0');

    $this->artisan('glyph:status')
        ->expectsOutputToContain('Every generated icon is level with the set it came from.')
        ->assertSuccessful();
});

it('compares the release the set pins against --ref without changing anything', function () {
    releasedSet([
        '1.0.0' => ['bell' => 'M1 1'],
        '2.0.0' => ['bell' => 'M9 9'],
    ]);

    $this->artisan('glyph:add', ['icons' => ['acme.bell']])->assertSuccessful();

    $this->artisan('glyph:status', ['--ref' => '2.0.0'])
        ->expectsOutputToContain('against 2.0.0')
        ->expectsOutputToContain('redrawn upstream')
        ->assertSuccessful();

    expect(recorded()['bell']['version'])->toBe('1.0.0');
});

it('keeps an icon its set no longer draws, and says so', function () {
    releasedSet([
        '1.0.0' => ['bell' => 'M1 1', 'x' => 'M2 2'],
        '1.1.0' => ['x' => 'M2 2'],
    ]);

    $this->artisan('glyph:add', ['icons' => ['acme.bell']])->assertSuccessful();

    config(['glyph.sets.acme.version' => '1.1.0']);

    $this->artisan('glyph:status', ['--update' => true])
        ->expectsOutputToContain('no longer in the set, kept')
        ->expectsOutputToContain('1 icon(s) are no longer in their set at this release, and were kept as they are.')
        ->assertSuccessful();

    expect(file_get_contents($this->icons.'/bell.blade.php'))->toContain('M1 1')
        ->and(recorded()['bell']['version'])->toBe('1.0.0');
});

it('follows an icon its set has renamed, and draws the new one under the old name', function () {
    // Lucide's `trash-2` is `trash` at the release the package pins.
    $this->artisan('glyph:add', ['icons' => ['lucide.trash'], '--from' => fixture('sets/lucide-map')])->assertSuccessful();

    renameGenerated('trash', 'trash-2');

    $lock = recorded();
    $lock['trash-2'] = ['set' => 'lucide', 'digest' => 'from-an-older-release'];
    file_put_contents($this->icons.'/.glyph.lock.json', json_encode($lock));

    $this->artisan('glyph:status', ['--set' => 'lucide', '--from' => fixture('sets/lucide-map')])
        ->expectsOutputToContain('renamed upstream to [trash]')
        ->assertSuccessful();

    $this->artisan('glyph:status', ['--set' => 'lucide', '--from' => fixture('sets/lucide-map'), '--update' => true])
        ->expectsOutputToContain('renamed upstream to [trash], regenerated')
        ->assertSuccessful();

    expect(file_exists($this->icons.'/trash-2.blade.php'))->toBeTrue()
        ->and(recorded()['trash-2'])->toMatchArray(['set' => 'lucide', 'name' => 'trash']);

    $this->artisan('glyph:status', ['--set' => 'lucide', '--from' => fixture('sets/lucide-map')])
        ->expectsOutputToContain('trash-2 (trash)')
        ->expectsOutputToContain('Every generated icon is level with the set it came from.')
        ->assertSuccessful();
});

it('compares an icon drawn under another name by the drawing it was read from', function () {
    $this->artisan('glyph:add', ['icons' => ['lucide.x'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    renameGenerated('x', 'x-mark');

    $this->artisan('glyph:status', ['--set' => 'lucide', '--from' => fixture('sets/lucide')])
        ->expectsOutputToContain('x-mark (x)')
        ->expectsOutputToContain('Every generated icon is level with the set it came from.')
        ->assertSuccessful();
});

it('checks an icon read from a directory only against a directory', function () {
    $this->artisan('glyph:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    $this->artisan('glyph:status')
        ->expectsOutputToContain('read from a directory, check it with --set and --from')
        ->expectsOutputToContain('1 icon(s) were not checked.')
        ->doesntExpectOutputToContain('Every generated icon is level')
        ->assertSuccessful();

    $this->artisan('glyph:status', ['--set' => 'lucide', '--from' => fixture('sets/lucide')])
        ->expectsOutputToContain('against a directory')
        ->expectsOutputToContain('unchanged')
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('forgets an icon whose file is gone with --update', function () {
    $this->artisan('glyph:add', ['icons' => ['lucide.bell', 'lucide.x'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    unlink($this->icons.'/bell.blade.php');

    $this->artisan('glyph:status', ['--set' => 'lucide', '--from' => fixture('sets/lucide')])
        ->expectsOutputToContain('gone')
        ->assertSuccessful();

    expect(recorded())->toHaveKey('bell');

    $this->artisan('glyph:status', ['--set' => 'lucide', '--from' => fixture('sets/lucide'), '--update' => true])
        ->expectsOutputToContain('gone, forgotten')
        ->assertSuccessful();

    expect(recorded())->not->toHaveKey('bell')->toHaveKey('x');
});

it('says when a set it recorded is no longer configured', function () {
    (new Filesystem)->ensureDirectoryExists($this->icons);
    file_put_contents($this->icons.'/.glyph.lock.json', json_encode(['bell' => ['set' => 'retired', 'version' => '1.0.0', 'digest' => 'abc']]));

    $this->artisan('glyph:status')
        ->expectsOutputToContain('not configured, not checked')
        ->expectsOutputToContain('1 icon(s) were not checked.')
        ->assertSuccessful();
});

it('fails where a set cannot be read', function () {
    releasedSet(['1.0.0' => ['bell' => 'M1 1']]);

    $this->artisan('glyph:add', ['icons' => ['acme.bell']])->assertSuccessful();

    config(['glyph.sets.acme.version' => '1.1.0']);

    $this->artisan('glyph:status', ['--offline' => true])
        ->expectsOutputToContain('No cached copy of [acme] at [1.1.0]')
        ->expectsOutputToContain('1 icon(s) were not checked.')
        ->doesntExpectOutputToContain('Every generated icon is level')
        ->assertFailed();
});

it('needs --set to read one directory or ref for icons from several sets', function (string $option) {
    $this->artisan('glyph:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();
    $this->artisan('glyph:add', ['icons' => ['hero.x-mark'], '--from' => fixture('sets/hero')])->assertSuccessful();

    $this->artisan('glyph:status', ["--{$option}" => fixture('sets/lucide')])
        ->expectsOutputToContain("The icons come from [hero], [lucide], and --{$option} is read as one of them. Name it with --set.")
        ->assertFailed();
})->with(['from', 'ref']);

it('refuses a set that is not configured', function () {
    $this->artisan('glyph:status', ['--set' => 'nope'])
        ->expectsOutputToContain('--set names [nope], which is not configured in [glyph.sets].')
        ->assertFailed();
});

it('passes over lockfile entries whose names are not icon names', function () {
    $this->artisan('glyph:add', ['icons' => ['lucide.bell'], '--from' => fixture('sets/lucide')])->assertSuccessful();

    $view = dirname($this->icons, 2).'/welcome.blade.php';
    file_put_contents($view, '<h1>Welcome</h1>');

    $lock = recorded();
    $lock['../../welcome'] = ['set' => 'lucide', 'name' => 'bell', 'digest' => 'tampered'];
    $lock['x'] = ['set' => 'lucide', 'name' => '../bell', 'digest' => 'tampered'];
    file_put_contents($this->icons.'/.glyph.lock.json', json_encode($lock));

    $this->artisan('glyph:status', ['--set' => 'lucide', '--from' => fixture('sets/lucide'), '--update' => true])
        ->expectsOutputToContain('has entries that were ignored, since they are not whole or not named like an icon: [../../welcome], [x].')
        ->doesntExpectOutputToContain('welcome  ')
        ->assertSuccessful();

    expect(file_get_contents($view))->toBe('<h1>Welcome</h1>')
        ->and(file_exists($this->icons.'/x.blade.php'))->toBeFalse();
});
