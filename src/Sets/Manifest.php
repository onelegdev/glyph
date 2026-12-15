<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Sets;

use InvalidArgumentException;
use Onelegdev\Icons\Sources\IconSource;

/**
 * Every name one release of a set draws, and the names those icons used to
 * have.
 *
 * Sets rename icons: Lucide's `triangle-alert` is `triangle-exclamation-point`
 * at 1.91.0, and `trash-2` is now `trash`. A name read out of an application
 * can be one the set has since dropped, so it is read through the manifest of
 * the release the set pins before anything is looked up by it.
 *
 * The package ships one per set in `resources/manifests`, written by
 * `composer manifests` from the release `config/icons.php` pins, so nothing is
 * fetched to read one.
 */
final readonly class Manifest
{
    /**
     * @var array<string, true>
     */
    private array $index;

    /**
     * @param  list<string>  $names  Sorted, each once.
     * @param  array<string, string>  $aliases  A former name, then the name it is drawn by now.
     */
    private function __construct(
        public string $set,
        public ?string $version,
        private array $names,
        private array $aliases,
    ) {
        $this->index = array_fill_keys($names, true);
    }

    /**
     * Read the manifest of a set out of the set itself.
     *
     * Every drawing's name, as `IconSet::names()` reads them, and every alias
     * the set records for them. An alias that is also the name of a drawing is
     * left out, since the drawing is what that name means. So is one claimed by
     * two icons, since there is no saying which one it meant.
     */
    public static function from(IconSet $set, IconSource $source): self
    {
        $names = $set->names($source);

        $claimed = [];

        if ($set->aliases !== null) {
            foreach ($names as $name) {
                foreach (self::former($set->aliases, $source, $name) as $alias) {
                    $claimed[$alias][] = $name;
                }
            }
        }

        $drawn = array_fill_keys($names, true);
        $aliases = [];

        foreach ($claimed as $alias => $by) {
            $alias = (string) $alias;

            if (! isset($drawn[$alias]) && count(array_unique($by)) === 1) {
                $aliases[$alias] = $by[0];
            }
        }

        ksort($aliases, SORT_STRING);

        return new self($set->name, $source->version(), $names, $aliases);
    }

    /**
     * The names one icon used to have, from the file its set records them in.
     *
     * An alias is a name or an object with one, which is how Lucide writes
     * them: `{"name": "trash-2", "deprecated": true}`.
     *
     * @param  string  $pattern  Where the set records them, with `{name}` in it.
     * @return list<string>
     */
    private static function former(string $pattern, IconSource $source, string $name): array
    {
        $path = str_replace('{name}', $name, $pattern);

        if (! $source->has($path)) {
            return [];
        }

        $document = json_decode($source->get($path), true);

        if (! is_array($document) || ! is_array($document['aliases'] ?? null)) {
            return [];
        }

        $former = [];

        foreach ($document['aliases'] as $alias) {
            $alias = is_array($alias) ? ($alias['name'] ?? null) : $alias;

            if (is_string($alias) && $alias !== '' && $alias !== $name) {
                $former[] = $alias;
            }
        }

        return $former;
    }

    /**
     * Read a manifest back from the JSON `toJson()` wrote.
     */
    public static function fromJson(string $json): self
    {
        $document = json_decode($json, true);

        if (! is_array($document) || ! is_string($document['set'] ?? null) || ! is_array($document['names'] ?? null)) {
            throw new InvalidArgumentException('An icon manifest is a JSON object with a [set] and a list of [names].');
        }

        $version = $document['version'] ?? null;

        // Keys and names are cast because PHP turns a numeric key into an
        // integer, and Bootstrap draws an icon called `123`.
        $names = [];

        foreach ($document['names'] as $name) {
            if (is_string($name) || is_int($name)) {
                $names[] = (string) $name;
            }
        }

        $aliases = [];

        foreach (is_array($document['aliases'] ?? null) ? $document['aliases'] : [] as $alias => $name) {
            if (is_string($name)) {
                $aliases[(string) $alias] = $name;
            }
        }

        $names = array_values(array_unique($names));

        sort($names, SORT_STRING);
        ksort($aliases, SORT_STRING);

        return new self($document['set'], is_string($version) ? $version : null, $names, $aliases);
    }

    /**
     * One name a line, so a release that renames an icon is a readable diff.
     */
    public function toJson(): string
    {
        return json_encode([
            'set' => $this->set,
            'version' => $this->version,
            'names' => $this->names,
            'aliases' => (object) $this->aliases,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * Every name the release draws, sorted.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return $this->names;
    }

    /**
     * Every former name the release still recognises, and the name it draws
     * that icon by now.
     *
     * @return array<string, string>
     */
    public function aliases(): array
    {
        return $this->aliases;
    }

    /**
     * Whether the release draws an icon by exactly this name.
     */
    public function has(string $name): bool
    {
        return isset($this->index[$name]);
    }

    /**
     * The name the release draws an icon by, given that name or a former one,
     * or null for a name it does not know at all.
     */
    public function resolve(string $name): ?string
    {
        if ($this->has($name)) {
            return $name;
        }

        return $this->aliases[$name] ?? null;
    }
}
