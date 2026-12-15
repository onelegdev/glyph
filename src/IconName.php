<?php

declare(strict_types=1);

namespace Onelegdev\Icons;

/**
 * The shape every icon name takes: lowercase words joined by `-` or `_`.
 *
 * A name becomes a file name and a Blade component, so one that does not
 * match is never trusted, whether it came from the command line, a set or
 * the lockfile.
 */
final class IconName
{
    /**
     * The name without anchors or delimiters, for a pattern that finds one
     * inside other text.
     */
    public const string WORDS = '[a-z0-9]+(?:[-_][a-z0-9]+)*';

    public const string PATTERN = '/^'.self::WORDS.'$/';

    public static function isValid(string $name): bool
    {
        return preg_match(self::PATTERN, $name) === 1;
    }
}
