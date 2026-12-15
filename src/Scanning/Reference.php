<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Scanning;

/**
 * One place a project names an icon.
 *
 * The offset is the byte where the name starts in the file, so a migration can
 * replace exactly that name, working from the end of the file back. Where an
 * expression gives no name that can be read, it is where the expression starts.
 */
final readonly class Reference
{
    /**
     * @param  string  $file  The file's path, as the scanner was given it.
     * @param  string|null  $name  Null for an expression that gives no name the scanner can read.
     * @param  string|null  $set  The set the name is drawn from, once classified.
     * @param  string|null  $expression  The source of an expression or array the name was read from.
     */
    public function __construct(
        public string $file,
        public int $offset,
        public int $line,
        public Pattern $pattern,
        public ?string $name,
        public ?string $set = null,
        public ?string $expression = null,
    ) {}

    /**
     * Whether the name is only what an expression or array might give, which
     * a migration reports rather than rewrites.
     */
    public function dynamic(): bool
    {
        return $this->pattern->isDynamic();
    }

    public function withSet(string $set): self
    {
        return new self($this->file, $this->offset, $this->line, $this->pattern, $this->name, $set, $this->expression);
    }
}
