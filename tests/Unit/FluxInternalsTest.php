<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Onelegdev\Glyph\Scanning\FluxInternals;

it('lists every Flux component that draws an icon inline', function (): void {
    $views = InstalledVersions::getInstallPath('livewire/flux').'/stubs/resources/views/flux';

    $inline = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        // Windows separates the directories with a backslash.
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($views) + 1));

        // Flux's own icons are what `icons()` reads, not inline drawing.
        if (str_starts_with($path, 'icon/') || ! str_contains((string) file_get_contents($file->getPathname()), '<svg')) {
            continue;
        }

        $inline[] = str_replace(['/index.blade.php', '.blade.php', '/'], ['', '', '.'], $path);
    }

    sort($inline);

    $listed = array_keys(FluxInternals::INLINE['flux']);
    sort($listed);

    expect($inline)->toBe($listed);
});
