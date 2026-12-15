<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Migration;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Throwable;

/**
 * Files to write and files to delete, changed together or not at all.
 *
 * Every new file is written beside the one it replaces first, which is where
 * a full disk or a directory that cannot be written to shows. Only then are
 * the files moved: each one there already aside, and the new one in its
 * place. A move does not need room on the disk, so one that fails is rare,
 * and what was moved aside is moved back.
 */
final class Changeset
{
    /** @var array<string, string> */
    private array $writes = [];

    /** @var array<string, true> */
    private array $deletes = [];

    public function __construct(private readonly Filesystem $files) {}

    public function put(string $path, string $contents): void
    {
        unset($this->deletes[$path]);

        $this->writes[$path] = $contents;
    }

    public function delete(string $path): void
    {
        unset($this->writes[$path]);

        $this->deletes[$path] = true;
    }

    /**
     * Make every change, or none of them.
     *
     * @throws RuntimeException When a change could not be made. Its message
     *                          says whether the files are as they were, and
     *                          if not, which are not.
     */
    public function commit(): void
    {
        $staged = [];

        try {
            foreach ($this->writes as $path => $contents) {
                $this->files->ensureDirectoryExists(dirname($path));

                $staged[$path] = $this->aside($path, 'new');

                if ($this->files->put($staged[$path], $contents) === false) {
                    throw new RuntimeException("[{$path}] could not be written.");
                }
            }
        } catch (Throwable $e) {
            $this->discard($staged);

            throw new RuntimeException($this->reason($e).' Nothing was changed.', previous: $e);
        }

        /** @var array<string, string> $moved The files moved aside, by where they were. */
        $moved = [];

        /** @var list<string> $placed */
        $placed = [];

        try {
            foreach ([...array_keys($staged), ...array_keys($this->deletes)] as $path) {
                // Recorded once it is aside, and not before: a file that could
                // not be moved is still where it was, with nothing to put back.
                if ($this->files->exists($path)) {
                    $this->move($path, $aside = $this->aside($path, 'old'));

                    $moved[$path] = $aside;
                }

                if (isset($staged[$path])) {
                    $this->move($staged[$path], $path);

                    $placed[] = $path;
                }
            }
        } catch (Throwable $e) {
            $this->rollBack($staged, $moved, $placed, $e);
        }

        $this->discard($moved);
    }

    /**
     * Put back what was moved aside, and say what could not be.
     *
     * @param  array<string, string>  $staged
     * @param  array<string, string>  $moved
     * @param  list<string>  $placed
     */
    private function rollBack(array $staged, array $moved, array $placed, Throwable $e): never
    {
        $stuck = [];

        foreach ($placed as $path) {
            if (! isset($moved[$path]) && ! $this->files->delete($path)) {
                $stuck[] = "[{$path}] is new, and could not be removed.";
            }
        }

        foreach ($moved as $path => $aside) {
            try {
                $this->move($aside, $path);
            } catch (Throwable) {
                $stuck[] = "[{$path}] could not be put back. It is at [{$aside}].";
            }
        }

        $this->discard($staged);

        if ($stuck === []) {
            throw new RuntimeException($this->reason($e).' Nothing was changed.', previous: $e);
        }

        throw new RuntimeException($this->reason($e).' What was changed could not all be undone: '.implode(' ', $stuck), previous: $e);
    }

    /**
     * @throws RuntimeException
     */
    private function move(string $from, string $to): void
    {
        if (! $this->files->move($from, $to)) {
            throw new RuntimeException("[{$from}] could not be moved to [{$to}].");
        }
    }

    /**
     * A name beside a path that nothing else uses, and that no scan takes for
     * an icon or a view.
     */
    private function aside(string $path, string $suffix): string
    {
        return dirname($path).'/.'.basename($path).'.'.bin2hex(random_bytes(4)).'.'.$suffix;
    }

    /**
     * @param  array<string, string>  $paths
     */
    private function discard(array $paths): void
    {
        foreach ($paths as $path) {
            if ($this->files->exists($path)) {
                $this->files->delete($path);
            }
        }
    }

    private function reason(Throwable $e): string
    {
        return rtrim($e->getMessage(), '.').'.';
    }
}
