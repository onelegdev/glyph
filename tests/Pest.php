<?php

declare(strict_types=1);

use Onelegdev\Icons\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * The bytes of a gzipped tar holding these files under one top-level
 * directory, the way npm and GitHub wrap theirs.
 *
 * Built at a path of its own each time: `PharData` caches archives by file name
 * for the life of the process.
 *
 * @param  array<string, string>  $files
 */
function tarball(array $files, string $wrapper = 'package/'): string
{
    $path = sys_get_temp_dir().'/onelegdev-icons-archive-'.bin2hex(random_bytes(8));

    $archive = new PharData($path.'.tar');

    foreach ($files as $entry => $contents) {
        $archive->addFromString($wrapper.$entry, $contents);
    }

    $archive->compress(Phar::GZ);

    $bytes = (string) file_get_contents($path.'.tar.gz');

    unset($archive);

    Phar::unlinkArchive($path.'.tar');
    Phar::unlinkArchive($path.'.tar.gz');

    return $bytes;
}
