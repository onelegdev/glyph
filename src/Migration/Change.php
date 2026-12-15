<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Migration;

use Onelegdev\Icons\Mapping\Concept;
use Onelegdev\Icons\Scanning\Reference;

/**
 * One name a migration carries to the target set, or leaves where it is.
 */
final readonly class Change
{
    /**
     * @param  string  $set  The set the name is drawn from now.
     * @param  string|null  $target  The target set's name for the icon, where it has one.
     * @param  bool  $migrates  Whether the migration carries it over: mapped, or a guess `--accept-guesses` accepts.
     * @param  list<Reference>  $references  Every place the name is written, closing tags included.
     */
    public function __construct(
        public string $name,
        public string $set,
        public Status $status,
        public ?string $target,
        public ?Concept $concept,
        public bool $migrates,
        public array $references = [],
    ) {}

    /**
     * How many places draw the icon. A closing tag is part of its opening one.
     */
    public function uses(): int
    {
        return count(array_filter($this->references, fn (Reference $reference): bool => $reference->pattern->isUse()));
    }

    /**
     * How many of those places only might, in an expression or an array, and
     * are left for a person to change.
     */
    public function dynamic(): int
    {
        return count(array_filter($this->references, fn (Reference $reference): bool => $reference->dynamic()));
    }

    /**
     * Whether the migration writes a new name in its place.
     */
    public function renames(): bool
    {
        return $this->migrates && $this->target !== null && $this->target !== $this->name;
    }
}
