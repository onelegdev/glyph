<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Scanning;

/**
 * How a reference names its icon, which decides whether a migration can
 * rewrite it.
 */
enum Pattern: string
{
    /**
     * `<flux:icon.x-mark />`: the name is part of the component's.
     */
    case Component = 'component';

    /**
     * `</flux:icon.x-mark>`: rewritten with its opening tag, and not a use of
     * its own.
     */
    case ClosingTag = 'closing-tag';

    /**
     * `icon="x-mark"` on any Flux component, and `name="x-mark"` on
     * `<flux:icon>`.
     */
    case Attribute = 'attribute';

    /**
     * `:icon="'x-mark'"`: a bound attribute whose expression is one string.
     */
    case Literal = 'literal';

    /**
     * `:icon="$icon"` or `icon="{{ $icon }}"`: an expression, read only for the
     * names it might evaluate to.
     */
    case Expression = 'expression';

    /**
     * `'icon' => 'home'`: an array that probably ends up in an icon attribute,
     * like a list of navigation links.
     */
    case ArrayValue = 'array';

    /**
     * `resources/views/flux/icon/x-mark.blade.php`: the file that draws a name,
     * rather than a use of it.
     */
    case File = 'file';

    /**
     * Whether the reference is somewhere an icon is drawn, so it counts as a
     * use of the name.
     */
    public function isUse(): bool
    {
        return $this !== self::ClosingTag && $this !== self::File;
    }

    /**
     * Whether the name is written out where Flux reads it, so a migration can
     * replace it with another. The name an expression or an array might give
     * is only a guess at what reaches Flux.
     */
    public function isDynamic(): bool
    {
        return $this === self::Expression || $this === self::ArrayValue;
    }
}
