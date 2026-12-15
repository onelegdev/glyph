<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Migration;

/**
 * What a migration does with one name.
 */
enum Status: string
{
    /**
     * The map names the icon in the target set.
     */
    case Mapped = 'mapped';

    /**
     * The map does not say, but the target set draws an icon by the same name.
     * Only a person can tell whether it is the same icon, so it moves only
     * with `--accept-guesses`.
     */
    case Guess = 'guess';

    /**
     * The target set has nothing for it, or nothing the map or a name can
     * find, and Flux draws nothing in its place. It stays as it is.
     */
    case Missing = 'missing';

    /**
     * The target set has nothing for it, but Flux draws the same icon itself
     * by its Heroicons name. The name is rewritten to that, and Flux draws it.
     */
    case Flux = 'flux';

    /**
     * Already drawn from the target set.
     */
    case Unchanged = 'unchanged';

    /**
     * Drawn from no set anyone knows, like a logo. It stays as it is.
     */
    case Custom = 'custom';

    /**
     * Drawn from a set other than the one `--from` names. It stays as it is.
     */
    case Skipped = 'skipped';
}
