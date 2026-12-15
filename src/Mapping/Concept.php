<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Mapping;

use InvalidArgumentException;
use Onelegdev\Glyph\IconName;

/**
 * One thing an icon stands for, and the name each set draws it by.
 *
 * Keyed by what it is rather than by any one set's name for it: the starter
 * kit draws its dashboard link with Lucide's `layout-grid` and the rest of
 * itself with Heroicons, so no single set's names can be the key.
 */
final readonly class Concept
{
    /**
     * The keys of a row that are about the concept rather than a set.
     */
    private const array RESERVED = ['used_by', 'class'];

    /**
     * @param  list<string>  $usedBy  Who draws this by name without asking: `flux`, `flux-pro`, `starter-kit`.
     * @param  string|null  $class  Classes the icon needs whichever set draws it, like `animate-spin`.
     * @param  array<string, non-empty-list<string>|null>  $sets  Each set's names for it, the one to draw first; null where the set has nothing.
     */
    private function __construct(
        public string $key,
        public array $usedBy,
        public ?string $class,
        private array $sets,
    ) {}

    /**
     * Read one row of the map, checked rather than assumed: an application's
     * own rows come from its config.
     */
    public static function fromArray(string $key, mixed $row): self
    {
        if (! is_array($row)) {
            throw new InvalidArgumentException("Icon map row [{$key}] is not an array of the name each set draws it by.");
        }

        $usedBy = self::list($row['used_by'] ?? [])
            ?? throw new InvalidArgumentException("Icon map row [{$key}] has a [used_by] that is not a list of names, like ['flux', 'starter-kit'].");

        $class = $row['class'] ?? null;

        if ($class !== null && (! is_string($class) || trim($class) === '')) {
            throw new InvalidArgumentException("Icon map row [{$key}] has a [class] that is not a list of classes, like 'animate-spin'.");
        }

        if (is_string($class) && ! self::classes($class)) {
            throw new InvalidArgumentException("Icon map row [{$key}] has the [class] [{$class}], which holds a character no Tailwind class uses, or [@endphp]. It is written into a generated component's @php block.");
        }

        $sets = [];

        foreach ($row as $set => $names) {
            if (in_array($set, self::RESERVED, true)) {
                continue;
            }

            $sets[(string) $set] = self::cell($key, (string) $set, $names);
        }

        return new self($key, $usedBy, is_string($class) ? trim($class) : null, $sets);
    }

    /**
     * Whether a string is classes as Tailwind spells them, variants, arbitrary
     * values and container queries included.
     *
     * The class lands in a `@php` block of every component the row draws, so
     * nothing that ends the block or the string it sits in.
     */
    public static function classes(string $class): bool
    {
        return preg_match('/^[A-Za-z0-9\s_\-:\/.\[\]()%#!&@*,=+<>~\']+$/', $class) === 1
            && stripos($class, '@endphp') === false;
    }

    /**
     * One set's cell: a name, a list of names, or null for nothing.
     *
     * @return non-empty-list<string>|null
     */
    private static function cell(string $key, string $set, mixed $names): ?array
    {
        if ($names === null) {
            return null;
        }

        $names = self::list(is_string($names) ? [$names] : $names);

        if ($names === null || $names === []) {
            throw new InvalidArgumentException("Icon map row [{$key}] names [{$set}] by something that is not an icon name. Give a name, a list of names with the one to draw first, or null where the set has nothing.");
        }

        foreach ($names as $name) {
            if (! IconName::isValid($name)) {
                throw new InvalidArgumentException("Icon map row [{$key}] names [{$set}] icon [{$name}], which is not an icon name: lowercase words joined by [-] or [_], like [x-mark]. It is written into Blade views and used as a file name.");
            }
        }

        return $names;
    }

    /**
     * A list of non-empty strings, each once, or null for anything else.
     *
     * @return list<string>|null
     */
    private static function list(mixed $value): ?array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return null;
        }

        $list = [];

        foreach ($value as $item) {
            if (! is_string($item) || $item === '') {
                return null;
            }

            $list[] = $item;
        }

        return array_values(array_unique($list));
    }

    /**
     * The name a set draws this by, or null where the set has nothing for it
     * or the row does not say.
     */
    public function name(string $set): ?string
    {
        return $this->sets[$set][0] ?? null;
    }

    /**
     * Every name a set uses for this, the one to draw first.
     *
     * @return list<string>
     */
    public function names(string $set): array
    {
        return $this->sets[$set] ?? [];
    }

    /**
     * Whether the row says the set has nothing for this, which is a gap to
     * report rather than a name to guess at.
     */
    public function lacks(string $set): bool
    {
        return array_key_exists($set, $this->sets) && $this->sets[$set] === null;
    }

    /**
     * The sets the row speaks for, including those it says have nothing.
     *
     * @return list<string>
     */
    public function sets(): array
    {
        return array_keys($this->sets);
    }

    /**
     * Whether something draws this by name: Flux inside its own components,
     * Flux Pro, or the starter kit.
     */
    public function usedBy(string $who): bool
    {
        return in_array($who, $this->usedBy, true);
    }
}
