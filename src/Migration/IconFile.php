<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Migration;

/**
 * One icon file a migrated project needs, and what it takes to get it.
 */
final readonly class IconFile
{
    /**
     * Nothing there yet: generate it.
     */
    public const string WRITE = 'write';

    /**
     * A file of another set, this package's or one `flux:icon` wrote: generate
     * over it.
     */
    public const string REPLACE = 'replace';

    /**
     * This package already wrote that drawing there.
     */
    public const string CURRENT = 'current';

    /**
     * A file that credits no set, which somebody drew. It is left as it is.
     */
    public const string KEEP = 'keep';

    /**
     * Flux draws it, and nothing is in the way.
     */
    public const string FLUX = 'flux';

    /**
     * Flux draws it once the file of another set in its way is removed.
     */
    public const string REMOVE = 'remove';

    /**
     * @param  string  $name  The name the file is written under, which is what Blade and Flux ask for.
     * @param  string  $drawing  The target set's name for what it draws, or Flux's where Flux draws it.
     * @param  string|null  $class  Classes the icon needs whichever set draws it.
     * @param  bool  $flux  Whether Flux asks for it by name inside its own components.
     * @param  string|null  $replaces  The set of the file it replaces or removes.
     */
    public function __construct(
        public string $name,
        public string $drawing,
        public ?string $class,
        public bool $flux,
        public string $action,
        public ?string $replaces = null,
    ) {}

    /**
     * Whether the migration writes this file.
     */
    public function generates(): bool
    {
        return $this->action === self::WRITE || $this->action === self::REPLACE;
    }
}
