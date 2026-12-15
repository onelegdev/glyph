<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->cache = $this->workspace().'/cache';
});

const ICON_SETS_HEADERS = ['Set', 'Source', 'Version', 'Styles', 'Cached'];

/**
 * The table for the shipped sets, with some rows changed.
 *
 * @param  array<string, list<string>>  $changes
 * @return list<list<string>>
 */
function shippedSets(array $changes = []): array
{
    return array_values([...[
        'hero' => ['hero (default)', 'npm heroicons', '2.2.0', 'outline 24, solid 24/20/16', 'no'],
        'lucide' => ['lucide', 'github lucide-icons/lucide', '1.91.0', 'outline 24', 'no'],
        'tabler' => ['tabler', 'npm @tabler/icons', '3.58.0', 'outline 24, solid 24', 'no'],
        'phosphor' => ['phosphor', 'npm @phosphor-icons/core', '2.1.1', 'outline 24, solid 24', 'no'],
        'bootstrap' => ['bootstrap', 'npm bootstrap-icons', '1.13.2', 'outline 24, solid 24', 'no'],
        'remix' => ['remix', 'npm remixicon', '4.9.1', 'outline 24, solid 24', 'no'],
        'material' => ['material', 'npm @material-symbols/svg-400', '0.51.0', 'outline 24, solid 24', 'no'],
    ], ...$changes]);
}

it('lists every set with its source, release and styles', function () {
    $this->artisan('icons:sets')
        ->expectsTable(ICON_SETS_HEADERS, shippedSets())
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('marks the set the application draws from', function () {
    config(['icons.set' => 'lucide']);

    $this->artisan('icons:sets')
        ->expectsOutputToContain('lucide (default)')
        ->assertSuccessful();
});

it('says what is cached for the pinned release', function () {
    mkdir($this->cache.'/hero', 0777, true);
    file_put_contents($this->cache.'/hero/2.2.0.json', json_encode(['npm' => 'heroicons', 'resolved' => '2.2.0', 'complete' => true]));

    mkdir($this->cache.'/lucide', 0777, true);
    file_put_contents($this->cache.'/lucide/1.91.0.json', json_encode(['repo' => 'lucide-icons/lucide', 'complete' => false]));

    // A cache of another release is not a cache of this one.
    file_put_contents($this->cache.'/hero/2.1.0.json', json_encode(['complete' => true]));
    config(['icons.sets.tabler.version' => '3.0.0']);
    mkdir($this->cache.'/tabler', 0777, true);
    file_put_contents($this->cache.'/tabler/3.58.0.json', json_encode(['complete' => true]));

    $this->artisan('icons:sets')
        ->expectsTable(ICON_SETS_HEADERS, shippedSets([
            'hero' => ['hero (default)', 'npm heroicons', '2.2.0', 'outline 24, solid 24/20/16', 'yes'],
            'lucide' => ['lucide', 'github lucide-icons/lucide', '1.91.0', 'outline 24', 'partly'],
            'tabler' => ['tabler', 'npm @tabler/icons', '3.0.0', 'outline 24, solid 24', 'no'],
        ]))
        ->assertSuccessful();
});

it('lists a set with no upstream as one read with --from', function () {
    config(['icons.sets.drawn' => ['styles' => ['outline' => [24 => '{name}.svg']]]]);

    $this->artisan('icons:sets')
        ->expectsTable(ICON_SETS_HEADERS, shippedSets([
            'drawn' => ['drawn', '--from only', '', 'outline 24', ''],
        ]))
        ->assertSuccessful();
});

it('says what is wrong with a set it cannot read', function () {
    config(['icons.sets.broken' => ['styles' => ['duotone' => [24 => '{name}.svg']]]]);

    $this->artisan('icons:sets')
        ->expectsOutputToContain('Icon set [broken] declares the style [duotone]')
        ->assertFailed();
});
