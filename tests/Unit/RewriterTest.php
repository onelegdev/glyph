<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Onelegdev\Glyph\Migration\Edit;
use Onelegdev\Glyph\Migration\Rewriter;
use Onelegdev\Glyph\Scanning\Scanner;

/**
 * Every name the scanner finds in a source that can be rewritten, as edits
 * from it to the name the map gives.
 *
 * @param  array<string, string>  $names
 * @return list<Edit>
 */
function editsFor(string $source, array $names): array
{
    $edits = [];

    foreach ((new Scanner(new Filesystem))->references($source, 'view.blade.php') as $reference) {
        if ($reference->name !== null && ! $reference->dynamic() && isset($names[$reference->name])) {
            $edits[] = new Edit('view.blade.php', $reference->offset, $reference->line, $reference->name, $names[$reference->name]);
        }
    }

    return $edits;
}

it('replaces each name and nothing around it', function () {
    $source = <<<'BLADE'
        <flux:icon.x-mark variant="micro" class="x-mark"></flux:icon.x-mark>
        <flux:button icon="home" icon:trailing='x-mark' :icon:leading="'home'">Home</flux:button>
        <flux:icon name="home" />
        BLADE;

    expect(Rewriter::apply($source, editsFor($source, ['x-mark' => 'x', 'home' => 'house'])))->toBe(<<<'BLADE'
        <flux:icon.x variant="micro" class="x-mark"></flux:icon.x>
        <flux:button icon="house" icon:trailing='x' :icon:leading="'house'">Home</flux:button>
        <flux:icon name="house" />
        BLADE);
});

it('works from the end of the file back, whatever order the edits come in', function () {
    $source = '<flux:icon.home /><flux:icon.cog /><flux:icon.home />';

    $edits = array_reverse(editsFor($source, ['home' => 'house', 'cog' => 'settings']));

    expect(Rewriter::apply($source, $edits))->toBe('<flux:icon.house /><flux:icon.settings /><flux:icon.house />');
});

it('leaves a name an expression chooses, and the source with no edits as it is', function () {
    $source = <<<'BLADE'
        <flux:icon :icon="$open ? 'x-mark' : 'bars-2'" />
        BLADE;

    expect(editsFor($source, ['x-mark' => 'x', 'bars-2' => 'menu']))->toBe([])
        ->and(Rewriter::apply($source, []))->toBe($source);
});

it('refuses a file that changed since it was scanned', function () {
    $source = '<flux:icon.x-mark />';
    $edits = editsFor($source, ['x-mark' => 'x']);

    Rewriter::apply('<flux:icon.check />', $edits);
})->throws(RuntimeException::class, '[view.blade.php:1] no longer says [x-mark] where it was found');

it('refuses two edits in one place', function () {
    Rewriter::apply('<flux:icon.x-mark />', [
        new Edit('view.blade.php', 11, 1, 'x-mark', 'x'),
        new Edit('view.blade.php', 13, 1, 'mark', 'm'),
    ]);
})->throws(RuntimeException::class, 'has two names to rewrite in one place');

it('reads every file before it rewrites any', function () {
    $directory = sys_get_temp_dir().'/onelegdev-icons-rewriter-'.bin2hex(random_bytes(8));

    mkdir($directory);
    file_put_contents($directory.'/a.blade.php', '<flux:icon.home />');
    file_put_contents($directory.'/b.blade.php', '<flux:icon.check />');

    $rewriter = new Rewriter(new Filesystem);

    try {
        expect($rewriter->rewrite([
            $directory.'/a.blade.php' => [new Edit($directory.'/a.blade.php', 11, 1, 'home', 'house')],
        ]))->toBe([$directory.'/a.blade.php' => '<flux:icon.house />']);

        // Nothing is written: the rewritten source is returned for the
        // migration to write once everything has been worked out.
        expect(file_get_contents($directory.'/a.blade.php'))->toBe('<flux:icon.home />');

        $rewriter->rewrite([
            $directory.'/a.blade.php' => [new Edit($directory.'/a.blade.php', 11, 1, 'home', 'house')],
            $directory.'/b.blade.php' => [new Edit($directory.'/b.blade.php', 11, 1, 'x-mark', 'x')],
        ]);
    } finally {
        (new Filesystem)->deleteDirectory($directory);
    }
})->throws(RuntimeException::class, 'no longer says [x-mark]');
