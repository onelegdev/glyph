<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Targets;

use InvalidArgumentException;
use Onelegdev\Glyph\Sets\IconSet;
use Onelegdev\Glyph\Sources\IconSource;

/**
 * What a generated icon is and where it goes, chosen by `glyph.target`.
 *
 * The engine reads sets and sources the same way for every target. A target
 * decides which drawings one icon needs, how they become a component, and
 * where that component is written.
 */
interface Target
{
    /**
     * The directory icons are written into.
     */
    public function directory(): string;

    /**
     * The file one icon is written to.
     *
     * @throws InvalidArgumentException Where the name is not an icon name.
     */
    public function path(string $name): string;

    /**
     * The lockfile that records what was written, and from which release.
     */
    public function lockPath(): string;

    /**
     * The drawings one name resolves to, keyed by what the component switches
     * on. Empty when the set has no drawing for the name.
     *
     * @return array<string, array{path: string, size: int}>
     */
    public function cells(IconSet $set, IconSource $source, string $name): array;

    /**
     * The component for one icon, from the cells `cells()` resolved.
     *
     * @param  array<string, array{path: string, size: int}>  $cells
     * @param  string|null  $class  Classes the icon needs whichever set draws it, like the `animate-spin` of a spinner.
     */
    public function render(IconSet $set, IconSource $source, array $cells, ?string $class = null): string;
}
