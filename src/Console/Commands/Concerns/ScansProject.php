<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Console\Commands\Concerns;

use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * The paths a command scans for icon references, and how it shows them.
 *
 * @mixin Command
 */
trait ScansProject
{
    /**
     * The paths to scan: those given with `--path`, from the project's root,
     * or `glyph.paths`.
     *
     * @return list<string>
     */
    protected function paths(): array
    {
        /** @var list<string> $given */
        $given = (array) $this->option('path');

        if ($given === []) {
            $configured = config('glyph.paths');

            return array_values(array_filter(is_array($configured) ? $configured : [], is_string(...)));
        }

        $paths = [];

        foreach ($given as $path) {
            $absolute = preg_match('~^(?:/|\\\\|[A-Za-z]:[/\\\\])~', $path) === 1 ? $path : $this->laravel->basePath($path);

            if (! file_exists($absolute)) {
                throw new InvalidArgumentException("[{$path}] is not a file or directory to scan.");
            }

            $paths[] = $absolute;
        }

        return $paths;
    }

    /**
     * A path from the project's root where it is inside it, with forward
     * slashes, so a report reads the same on every machine.
     */
    protected function relative(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $base = rtrim(str_replace('\\', '/', $this->laravel->basePath()), '/').'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    private function section(string $title): void
    {
        $this->newLine();
        $this->line("  <options=bold>{$title}</>");
        $this->newLine();
    }
}
