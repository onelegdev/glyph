<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Mapping;

use InvalidArgumentException;
use Onelegdev\Icons\Sets\Manifest;

/**
 * What one set's icon is called in another.
 *
 * A name is looked up in three steps: read through its set's manifest, so a
 * name the set has since dropped means the icon it became; then to the concept
 * it stands for; then to the name the other set draws that concept by.
 *
 * The package's rows are in `resources/maps/core.php`. An application adds or
 * changes rows in `icons.map`.
 */
final class IconMap
{
    /**
     * Each set's names, and the concept each stands for: the map read
     * backwards, built once.
     *
     * @var array<string, array<string, string>>
     */
    private array $index = [];

    /**
     * @param  array<string, Concept>  $concepts
     * @param  array<string, Manifest>  $manifests  The manifest of each set, keyed by set.
     */
    private function __construct(
        private readonly array $concepts,
        private readonly array $manifests,
    ) {
        foreach ($concepts as $key => $concept) {
            foreach ($concept->sets() as $set) {
                foreach ($concept->names($set) as $name) {
                    $other = $this->index[$set][$name] ?? null;

                    // Read backwards, a name has to stand for one thing.
                    if ($other !== null) {
                        throw new InvalidArgumentException("The icon map gives [{$set}] icon [{$name}] to both [{$other}] and [{$key}]. A name stands for one concept, so give it to one of them.");
                    }

                    $this->index[$set][$name] = $key;
                }
            }
        }
    }

    /**
     * Build the map from rows, with an application's rows over them.
     *
     * An application's row for a concept the rows already have changes the
     * sets it mentions and keeps the others, so `['close' => ['tabler' => 'x']]`
     * is all it takes to change one cell.
     *
     * @param  array<string, Manifest>  $manifests
     */
    public static function fromArray(mixed $rows, mixed $overrides = [], array $manifests = []): self
    {
        $rows = self::rows($rows, 'The icon map');

        foreach (self::rows($overrides, '[icons.map]') as $key => $row) {
            $rows[$key] = is_array($row) && is_array($rows[$key] ?? null) ? array_replace($rows[$key], $row) : $row;
        }

        $concepts = [];

        foreach ($rows as $key => $row) {
            $concepts[$key] = Concept::fromArray($key, $row);
        }

        return new self($concepts, $manifests);
    }

    /**
     * Rows keyed by concept, which is a name.
     *
     * @return array<string, mixed>
     */
    private static function rows(mixed $rows, string $what): array
    {
        if ($rows === null) {
            return [];
        }

        if (! is_array($rows)) {
            throw new InvalidArgumentException("{$what} is not an array of rows keyed by concept.");
        }

        $keyed = [];

        foreach ($rows as $key => $row) {
            if (! is_string($key) || $key === '') {
                throw new InvalidArgumentException("{$what} has a row without a concept. Key each row by what the icon stands for, like 'close'.");
            }

            $keyed[$key] = $row;
        }

        return $keyed;
    }

    /**
     * Every concept, keyed by concept.
     *
     * @return array<string, Concept>
     */
    public function concepts(): array
    {
        return $this->concepts;
    }

    public function get(string $concept): ?Concept
    {
        return $this->concepts[$concept] ?? null;
    }

    /**
     * The concept a set's icon stands for, or null where the map has none.
     *
     * A name the map does not list is read through the set's manifest first,
     * so Lucide's `trash-2` finds the row that lists `trash`.
     */
    public function concept(string $set, string $name): ?Concept
    {
        $key = $this->index[$set][$name] ?? null;

        if ($key === null) {
            $current = ($this->manifests[$set] ?? null)?->resolve($name);

            $key = $current === null ? null : ($this->index[$set][$current] ?? null);
        }

        return $key === null ? null : $this->concepts[$key];
    }

    /**
     * What a set's icon is called in another set, or null where the map does
     * not say or says the other set has nothing for it.
     */
    public function map(string $from, string $name, string $to): ?string
    {
        return $this->concept($from, $name)?->name($to);
    }
}
