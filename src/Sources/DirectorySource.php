<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Sources;

use Illuminate\Filesystem\Filesystem;

/**
 * A set that is already on disk: `--from`, and the cache a fetched set is
 * unpacked into.
 *
 * It is the way to generate from a local checkout or from a folder of SVGs
 * somebody drew themselves, and it is what the test suite reads, so no test
 * can reach the network.
 */
final readonly class DirectorySource implements IconSource
{
    public function __construct(
        private Filesystem $files,
        private string $root,
    ) {}

    public function has(string $path): bool
    {
        return $this->files->isFile($this->path($path));
    }

    public function get(string $path): string
    {
        return $this->files->get($this->path($path));
    }

    /**
     * @return list<string>
     */
    public function names(string $directory): array
    {
        $path = $this->path($directory);

        if (! $this->files->isDirectory($path)) {
            return [];
        }

        $names = [];

        foreach ($this->files->files($path) as $file) {
            if ($file->getExtension() === 'svg') {
                $names[] = $file->getFilenameWithoutExtension();
            }
        }

        return $names;
    }

    public function version(): ?string
    {
        return null;
    }

    public function commit(): ?string
    {
        return null;
    }

    /**
     * A path inside the set, resolved against the root. The `rtrim` lets
     * `names('')` mean the root itself.
     */
    private function path(string $path): string
    {
        return rtrim($this->root.'/'.$path, '/');
    }
}
