<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Sources;

/**
 * Where drawings are read from.
 *
 * Every path is relative to the root of the set, like `24/solid/check.svg`,
 * never a path on disk and never a URL. What the root is belongs to the
 * source: a `--from` directory is one, and a subdirectory of a fetched package
 * or repository is another.
 */
interface IconSource
{
    /**
     * Whether this source holds a drawing at that path.
     *
     * A source that has to fetch to find out keeps what it fetched, since
     * `get()` is the next call for every path that answers true.
     */
    public function has(string $path): bool;

    /**
     * The bytes of one drawing, for a path `has()` has answered true for.
     */
    public function get(string $path): string;

    /**
     * The names of the SVGs in one directory of the set, without extensions.
     *
     * These are file names, not icon names: `IconSet::names()` reads each one
     * back through the set's patterns. An empty string asks about the root.
     *
     * @return list<string>
     */
    public function names(string $directory): array;

    /**
     * The release these drawings are, as it is pinned and stated.
     *
     * The resolved version of a package, the tag of a repository read at a
     * release, or the commit behind any other ref. Null for a directory, which
     * is not a release of anything.
     */
    public function version(): ?string;

    /**
     * The commit these drawings were cut from, where they come from a
     * repository and it is known. A tag can be moved, and this cannot.
     */
    public function commit(): ?string;
}
