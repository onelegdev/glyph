<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Sets;

use InvalidArgumentException;
use Onelegdev\Icons\Sources\IconSource;

/**
 * One icon set, as a matrix of styles against pixel sizes.
 *
 * Most sets fill one cell of it. Lucide is an outline at 24px. Tabler and
 * Phosphor add a solid style at 24px. Heroicons is the one that fills more:
 * an outline at 24px and a solid style at 24, 20 and 16px, because a 1.5px
 * stroke does not read that small. A cell a set leaves empty borrows the
 * largest drawing its style has, so one model covers all of them.
 *
 * Parsed once, here, so that everything downstream deals in checked values
 * rather than in whatever `config('icons.sets')` was left holding.
 */
final class IconSet
{
    /**
     * The styles a set may declare. They are what Flux's variants ask for.
     */
    public const array STYLES = ['outline', 'solid'];

    /**
     * @param  non-empty-array<string, non-empty-array<int, non-empty-list<string>>>  $styles  Style, then the sizes it is drawn at, each a list of candidate patterns.
     * @param  string|null  $version  The npm version, or the ref a repository is read at.
     * @param  string|null  $aliases  Where the set records the names an icon used to have, with `{name}` in it.
     * @param  string|null  $commit  The commit a repository's ref must be, where the config pins one.
     */
    private function __construct(
        public readonly string $name,
        public readonly string $notice,
        private readonly array $styles,
        public readonly ?string $npm = null,
        public readonly ?string $repo = null,
        public readonly ?string $version = null,
        public readonly string $path = '',
        public readonly bool $flatten = false,
        public readonly ?string $aliases = null,
        public readonly ?string $commit = null,
    ) {}

    /**
     * Read one set out of whatever the config file holds.
     *
     * Everything is checked rather than assumed: a set can come from an
     * application's published config, so a malformed one says what is wrong
     * with it instead of surfacing later as a type error.
     */
    public static function fromArray(string $name, mixed $definition): self
    {
        if (! is_array($definition)) {
            throw new InvalidArgumentException("Icon set [{$name}] is not an array.");
        }

        $styles = [];

        foreach ((array) ($definition['styles'] ?? []) as $style => $sizes) {
            if (! in_array($style, self::STYLES, true)) {
                throw new InvalidArgumentException("Icon set [{$name}] declares the style [{$style}]. A set draws [outline], [solid] or both.");
            }

            if (! is_array($sizes) || $sizes === []) {
                throw new InvalidArgumentException("Icon set [{$name}] has a [{$style}] style without any drawings.");
            }

            foreach ($sizes as $size => $cell) {
                if (! is_int($size) || $size < 1) {
                    throw new InvalidArgumentException("Icon set [{$name}] draws [{$style}] at [{$size}], which is not a size in pixels, like [24].");
                }

                $styles[$style][$size] = self::patterns($name, $cell);
            }

            krsort($styles[$style]);
        }

        if ($styles === []) {
            throw new InvalidArgumentException("Icon set [{$name}] needs at least one style.");
        }

        $npm = self::text($name, $definition, 'npm');
        $repo = self::text($name, $definition, 'repo');

        if ($npm !== null && $repo !== null) {
            throw new InvalidArgumentException("Icon set [{$name}] names both an [npm] package and a [repo]. Read it from one of them.");
        }

        $version = match (true) {
            $npm !== null => self::pinned($name, $definition, 'version', 'npm'),
            $repo !== null => self::pinned($name, $definition, 'ref', 'repo'),
            default => null,
        };

        // A tag can be moved to another commit, and the ref alone would not
        // say so. A commit pins what the tag means, and only a repository has
        // one to pin.
        $commit = self::text($name, $definition, 'commit');

        if ($commit !== null && $repo === null) {
            throw new InvalidArgumentException("Icon set [{$name}] pins a [commit] without a [repo]. Only a set read from a repository has a commit to pin.");
        }

        if ($commit !== null && preg_match('/^[0-9a-f]{40}$/', $commit) !== 1) {
            throw new InvalidArgumentException("Icon set [{$name}] pins the [commit] [{$commit}], which is not a full commit SHA. Give all 40 hex characters, in lower case.");
        }

        $flatten = $definition['flatten'] ?? false;

        if (! is_bool($flatten)) {
            throw new InvalidArgumentException("Icon set [{$name}] has a [flatten] that is not true or false.");
        }

        $notice = $definition['notice'] ?? null;

        if (is_string($notice) && ! self::comment($notice)) {
            throw new InvalidArgumentException("Icon set [{$name}] has a [notice] holding [--}}], [{{], [@] or [<?]. It is written into a Blade comment atop every component the set draws, where those would end the comment or be compiled.");
        }

        $aliases = self::text($name, $definition, 'aliases');

        if ($aliases !== null && ! str_contains($aliases, '{name}')) {
            throw new InvalidArgumentException("Icon set [{$name}] reads its aliases from [{$aliases}], which does not place the name. Put [{name}] where the icon's name goes, like [{name}.json].");
        }

        return new self(
            $name,
            is_string($notice) ? trim($notice) : '',
            $styles,
            $npm,
            $repo,
            $version,
            trim(self::text($name, $definition, 'path') ?? '', '/'),
            $flatten,
            $aliases,
            $commit,
        );
    }

    /**
     * Whether text can sit inside a Blade comment: nothing that ends it, and
     * nothing Blade reads before it strips comments.
     */
    public static function comment(string $text): bool
    {
        return preg_match('/--}}|{{|{!!|@|<\?/', $text) !== 1;
    }

    /**
     * The version a fetched set is read at, which it must declare.
     *
     * Sets rename icons between releases. Without a pinned version a name that
     * resolves today could stop resolving on the next fetch, with no error.
     *
     * @param  array<mixed>  $definition
     */
    private static function pinned(string $name, array $definition, string $key, string $source): string
    {
        return self::text($name, $definition, $key)
            ?? throw new InvalidArgumentException("Icon set [{$name}] reads a [{$source}] without a [{$key}]. Pin it to a release, so a name that works today keeps working.");
    }

    /**
     * The patterns one cell may be drawn by, in the order they are tried.
     *
     * A list is for a set that spells one cell two ways, where the first
     * pattern with a file behind it wins. A pattern places the name with
     * `{name}`, or splits it at its last hyphen with `{head}` and `{tail}`.
     *
     * @return non-empty-list<string>
     */
    private static function patterns(string $name, mixed $cell): array
    {
        $patterns = is_array($cell) ? array_values($cell) : [$cell];

        if ($patterns === []) {
            throw new InvalidArgumentException("Icon set [{$name}] has a drawing without a path.");
        }

        foreach ($patterns as $pattern) {
            if (! is_string($pattern) || $pattern === '') {
                throw new InvalidArgumentException("Icon set [{$name}] has a drawing without a path.");
            }

            $head = str_contains($pattern, '{head}');

            if ($head !== str_contains($pattern, '{tail}')) {
                throw new InvalidArgumentException("Icon set [{$name}] has a drawing at [{$pattern}] with only half of the split. Use [{head}] and [{tail}] together, like [{head}-fill-{tail}.svg].");
            }

            if ($head && str_contains($pattern, '{name}')) {
                throw new InvalidArgumentException("Icon set [{$name}] has a drawing at [{$pattern}] that places the name twice. Use [{name}], or [{head}] and [{tail}].");
            }

            if (! $head && ! str_contains($pattern, '{name}')) {
                throw new InvalidArgumentException("Icon set [{$name}] has a drawing at [{$pattern}] that does not place the name. Put [{name}] where the icon's name goes.");
            }
        }

        return $patterns;
    }

    /**
     * One optional string key of a set, checked rather than assumed.
     *
     * @param  array<mixed>  $definition
     */
    private static function text(string $name, array $definition, string $key): ?string
    {
        $value = $definition[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException("Icon set [{$name}] has a [{$key}] that is not a name.");
        }

        return $value;
    }

    /**
     * The styles this set draws, in the order the config declares them.
     *
     * @return non-empty-list<string>
     */
    public function styles(): array
    {
        return array_keys($this->styles);
    }

    /**
     * The sizes one style is drawn at, largest first.
     *
     * @return list<int>
     */
    public function sizes(string $style): array
    {
        return array_keys($this->styles[$style] ?? []);
    }

    /**
     * Whether this set has a drawing made for exactly this cell.
     */
    public function draws(string $style, int $size): bool
    {
        return isset($this->styles[$style][$size]);
    }

    /**
     * The size the drawing for a cell is made at, or null for a style the set
     * does not have.
     *
     * The cell's own size where the style is drawn at it, and otherwise the
     * largest size the style has. The largest rather than the nearest: a 16px
     * glyph stretched to 24px looks like a mistake, and a 24px one shrunk to
     * 16px looks like a smaller icon.
     */
    public function drawnAt(string $style, int $size): ?int
    {
        if ($this->draws($style, $size)) {
            return $size;
        }

        return $this->sizes($style)[0] ?? null;
    }

    /**
     * Where one name could be drawn for one cell, relative to the set's root,
     * in the order the files should be looked for.
     *
     * Empty where the cell has nothing to offer: a style the set does not have,
     * or a split pattern and a name with no hyphen to split at.
     *
     * @return list<string>
     */
    public function paths(string $style, int $size, string $name): array
    {
        $at = $this->drawnAt($style, $size);

        if ($at === null) {
            return [];
        }

        $paths = [];

        foreach ($this->styles[$style][$at] as $pattern) {
            $path = self::place($pattern, $name);

            if ($path !== null) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * One pattern with a name put into it, or null where the name cannot fill
     * it: `{head}-fill-{tail}.svg` needs a hyphen to split at.
     */
    private static function place(string $pattern, string $name): ?string
    {
        if (str_contains($pattern, '{name}')) {
            return str_replace('{name}', $name, $pattern);
        }

        $cut = strrpos($name, '-');

        if ($cut === false) {
            return null;
        }

        return str_replace(
            ['{head}', '{tail}'],
            [substr($name, 0, $cut), substr($name, $cut + 1)],
            $pattern,
        );
    }

    /**
     * Every icon name this set has, read from a source's listing.
     *
     * A file is read back through the patterns that would have named it, so
     * Phosphor's `fill/heart-fill.svg` is the solid drawing of `heart` rather
     * than an icon called `heart-fill`.
     *
     * @return list<string>
     */
    public function names(IconSource $source): array
    {
        $names = [];

        foreach ($this->directories() as $directory) {
            foreach ($source->names($directory) as $file) {
                $name = $this->nameFor($directory, $file);

                if ($name !== null) {
                    $names[] = $name;
                }
            }
        }

        $names = array_values(array_unique($names));

        sort($names, SORT_STRING);

        return $names;
    }

    /**
     * Every directory a drawing could be in, derived from the patterns: a flat
     * set's only pattern is `{name}.svg`, which is the root itself.
     *
     * @return list<string>
     */
    public function directories(): array
    {
        $directories = [];

        foreach ($this->styles as $sizes) {
            foreach ($sizes as $patterns) {
                foreach ($patterns as $pattern) {
                    $directories[] = self::directory($pattern);
                }
            }
        }

        return array_values(array_unique($directories));
    }

    /**
     * The icon a file in one of those directories is a drawing of, or null for
     * a file no pattern accounts for.
     *
     * The shortest answer wins where two patterns share a directory, which is a
     * flat set that marks its solid style with a suffix: `{name}` reads
     * `heart-fill` as itself and `{name}-fill` reads it as `heart`, and the
     * second is the drawing it is.
     */
    public function nameFor(string $directory, string $file): ?string
    {
        $names = [];

        foreach ($this->styles as $sizes) {
            foreach ($sizes as $patterns) {
                foreach ($patterns as $pattern) {
                    $name = self::read($directory, $pattern, $file);

                    if ($name !== null) {
                        $names[] = $name;
                    }
                }
            }
        }

        usort($names, fn (string $a, string $b): int => strlen($a) <=> strlen($b));

        return $names[0] ?? null;
    }

    /**
     * One pattern run backwards over one filename, without its extension.
     *
     * `{tail}` is one segment and `{head}` is the rest, which is the exact
     * inverse of the split `place()` makes at the last hyphen.
     */
    private static function read(string $directory, string $pattern, string $file): ?string
    {
        if (self::directory($pattern) !== $directory) {
            return null;
        }

        $expression = str_replace(
            [preg_quote('{name}', '/'), preg_quote('{head}', '/'), preg_quote('{tail}', '/')],
            ['(?<name>.+)', '(?<head>.+)', '(?<tail>[^-]+)'],
            preg_quote(pathinfo($pattern, PATHINFO_FILENAME), '/'),
        );

        if (preg_match('/^'.$expression.'$/', $file, $matches) !== 1) {
            return null;
        }

        return $matches['name'] ?? $matches['head'].'-'.$matches['tail'];
    }

    /**
     * The directory half of a pattern, which is empty for a flat set.
     */
    private static function directory(string $pattern): string
    {
        return trim(trim(dirname($pattern), '.'), '/');
    }
}
