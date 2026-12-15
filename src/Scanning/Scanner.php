<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Scanning;

use Illuminate\Filesystem\Filesystem;
use Onelegdev\Glyph\IconName;

/**
 * Finds every place a project names an icon.
 *
 * It reads the source, not compiled Blade, and records where each name starts,
 * so a migration can replace exactly that name. A name written out where Flux
 * reads it is a use. A name an expression or array might give is recorded too,
 * as what it is: a guess for a person to check.
 */
final readonly class Scanner
{
    /**
     * Directories at the top of a scanned one that hold no views or code of
     * the project's own, compiled views included. Only at the top:
     * `resources/views/vendor` holds views the project published to change.
     */
    private const array SKIP = ['vendor', 'node_modules', 'storage', 'bootstrap/cache'];

    /**
     * The start of a Flux component tag, `<flux:button` or `<x-flux::button`,
     * and its name.
     */
    private const string TAG = '/<(?:flux:|x-flux::)([\w\-:.]+)/';

    private const string CLOSING_TAG = '#</(?:flux:|x-flux::)icon\.('.IconName::WORDS.')\s*>#';

    /**
     * One attribute of a component tag, from where the one before it ended.
     *
     * Read the way Blade's component compiler reads them, so a value runs to
     * its closing quote whatever it holds: `x-show="a > b"` does not end the
     * tag early.
     */
    private const string ATTRIBUTE = <<<'REGEX'
        /\G\s+(?:
            @(?:class|style)(?<parens>\((?:[^()]++|(?&parens))*\))
          | \{\{\s*\$attributes(?:[^}]+?)?\s*\}\}
          | :\$(?<short>\w+)
          | (?<name>[\w\-:.@%]+)(?:=(?:"(?<double>[^"]*)"|'(?<single>[^']*)'|(?<bare>[^\s'"=<>]+)))?
        )/x
        REGEX;

    /**
     * The attributes Flux components read an icon name from, whatever the
     * spelling: `icon:trailing`, `icon-trailing` and `iconTrailing` are one
     * prop. `icon:variant` and `icon:class` are not names.
     */
    private const array ICON_ATTRIBUTES = [
        'icon', 'icon:trailing', 'icon-trailing', 'iconTrailing', 'icon:leading', 'icon-leading', 'iconLeading',
    ];

    /**
     * `<flux:icon>` reads its name from `name` or `icon`.
     */
    private const array ICON_COMPONENT_ATTRIBUTES = ['icon', 'name'];

    /**
     * An array entry under one of those props, `'icon' => 'home'`.
     */
    private const string ARRAY_ENTRY = <<<'REGEX'
        /(['"])icon(?::trailing|:leading|-trailing|-leading|Trailing|Leading)?\1\s*=>\s*(['"])([a-z0-9]+(?:[-_][a-z0-9]+)*)\2/
        REGEX;

    /**
     * A PHP string literal in single or double quotes.
     */
    private const string STRING = <<<'REGEX'
        /'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*"/
        REGEX;

    public function __construct(
        private Filesystem $files,
    ) {}

    /**
     * Every reference in the PHP and Blade files under the paths, file by
     * file, and then every file in the icon directory.
     *
     * @param  list<string>  $paths  Files and directories to look for uses in.
     * @param  string|null  $icons  The directory icons are drawn in. Its files are recorded as what draws each name, and not searched for uses.
     * @return list<Reference>
     */
    public function scan(array $paths, ?string $icons = null): array
    {
        $icons = $icons === null ? null : $this->normalize($icons);

        $references = [];

        foreach ($this->sources($paths, $icons) as $file) {
            array_push($references, ...$this->references($this->files->get($file), $file));
        }

        return [...$references, ...$this->drawn($icons)];
    }

    /**
     * Every reference in one file's source, in the order they appear.
     *
     * @return list<Reference>
     */
    public function references(string $source, string $file): array
    {
        // Blade comments render nothing, so nothing in them is a use. They are
        // blanked rather than cut, so every offset is still the file's own.
        $source = (string) preg_replace_callback(
            '/\{\{--.*?--\}\}/s',
            fn (array $comment): string => self::blank($comment[0]),
            $source,
        );

        // Nor do PHP comments run, in a file that is PHP rather than a view:
        // a config file's docblock can show `'icon' => 'home'` as an example.
        if (! str_ends_with($file, '.blade.php')) {
            $source = self::withoutPhpComments($source);
        }

        $references = [];

        preg_match_all(self::TAG, $source, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($tags as $tag) {
            [$component, $at] = $tag[1];

            array_push($references, ...$this->tag($source, $file, $component, $at));
        }

        preg_match_all(self::CLOSING_TAG, $source, $closing, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($closing as [, [$name, $at]]) {
            $references[] = $this->reference($source, $file, $at, Pattern::ClosingTag, $name);
        }

        preg_match_all(self::ARRAY_ENTRY, $source, $entries, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($entries as $entry) {
            [$name, $at] = $entry[3];

            $references[] = $this->reference($source, $file, $at, Pattern::ArrayValue, $name, $entry[0][0]);
        }

        usort($references, fn (Reference $a, Reference $b): int => $a->offset <=> $b->offset);

        return $references;
    }

    /**
     * The references one Flux component tag holds: its own name, for
     * `<flux:icon.x-mark>`, or the icon attributes on it.
     *
     * @return list<Reference>
     */
    private function tag(string $source, string $file, string $component, int $at): array
    {
        if (str_starts_with($component, 'icon.')) {
            $name = substr($component, 5);

            return IconName::isValid($name)
                ? [$this->reference($source, $file, $at + 5, Pattern::Component, $name)]
                : [];
        }

        $names = $component === 'icon' ? self::ICON_COMPONENT_ATTRIBUTES : self::ICON_ATTRIBUTES;
        $offset = $at + strlen($component);
        $references = [];

        while (preg_match(self::ATTRIBUTE, $source, $match, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $offset) === 1) {
            $offset = $match[0][1] + strlen((string) $match[0][0]);

            // `:$icon`, short for `:icon="$icon"`.
            [$short, $shortAt] = $match['short'];

            if ($short !== null) {
                if (in_array($short, $names, true)) {
                    $references[] = $this->reference($source, $file, $shortAt, Pattern::Expression, null, '$'.$short);
                }

                continue;
            }

            [$attribute] = $match['name'];
            [$value, $valueAt] = match (true) {
                $match['double'][0] !== null => $match['double'],
                $match['single'][0] !== null => $match['single'],
                default => $match['bare'],
            };

            if ($attribute === null || $value === null) {
                continue;
            }

            // `::icon` is escaped: it reaches the page as `:icon`, for Alpine.
            $bound = str_starts_with($attribute, ':') && ! str_starts_with($attribute, '::');

            if (! in_array($bound ? substr($attribute, 1) : $attribute, $names, true)) {
                continue;
            }

            array_push($references, ...($bound
                ? $this->bound($source, $file, $value, $valueAt)
                : $this->attribute($source, $file, $value, $valueAt)));
        }

        return $references;
    }

    /**
     * `icon="x-mark"`, or a value that echoes an expression.
     *
     * @return list<Reference>
     */
    private function attribute(string $source, string $file, string $value, int $at): array
    {
        if (str_contains($value, '{{') || str_contains($value, '{!!')) {
            return $this->expression($source, $file, $value, $at);
        }

        return IconName::isValid($value)
            ? [$this->reference($source, $file, $at, Pattern::Attribute, $value)]
            : [];
    }

    /**
     * `:icon="…"`: one string, which is as good as written out, or an
     * expression.
     *
     * @return list<Reference>
     */
    private function bound(string $source, string $file, string $expression, int $at): array
    {
        $trimmed = trim($expression);

        // No icon at all, which a component is often handed.
        if (in_array(strtolower($trimmed), ['', 'null', 'false', "''", '""'], true)) {
            return [];
        }

        $lead = strlen($expression) - strlen(ltrim($expression));

        if (preg_match('/^([\'"])('.IconName::WORDS.')\1$/', $trimmed, $literal) === 1) {
            return [$this->reference($source, $file, $at + $lead + 1, Pattern::Literal, $literal[2])];
        }

        return $this->expression($source, $file, $expression, $at);
    }

    /**
     * The names an expression might give: each string in it that reads as an
     * icon name and is not compared with, joined to, or used as a key. In
     * `$role === 'member' ? 'eye' : 'pencil'` that is `eye` and `pencil`.
     *
     * An expression that gives none is still recorded, without a name, so it
     * is reported for a person to follow.
     *
     * @return list<Reference>
     */
    private function expression(string $source, string $file, string $expression, int $at): array
    {
        $text = trim($expression);
        $references = [];

        preg_match_all(self::STRING, $expression, $strings, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($strings as [[$literal, $offset]]) {
            $name = substr($literal, 1, -1);

            if (! IconName::isValid($name)) {
                continue;
            }

            $before = rtrim(substr($expression, 0, $offset));
            $after = ltrim(substr($expression, $offset + strlen($literal)));

            $compared = preg_match('/(?:[=!<>]=|<>|<|(?<![=-])>|\.)$/', $before) === 1
                || preg_match('/^(?:=>|[=!]=|<|>|\.)/', $after) === 1;

            $key = str_ends_with($before, '[') && str_starts_with($after, ']');

            if (! $compared && ! $key) {
                $references[] = $this->reference($source, $file, $at + $offset + 1, Pattern::Expression, $name, $text);
            }
        }

        if ($references === []) {
            $lead = strlen($expression) - strlen(ltrim($expression));

            $references[] = $this->reference($source, $file, $at + $lead, Pattern::Expression, null, $text);
        }

        return $references;
    }

    private function reference(string $source, string $file, int $offset, Pattern $pattern, ?string $name, ?string $expression = null): Reference
    {
        return new Reference(
            file: $file,
            offset: $offset,
            line: substr_count($source, "\n", 0, $offset) + 1,
            pattern: $pattern,
            name: $name,
            expression: $expression,
        );
    }

    /**
     * Every file in the icon directory that draws a name.
     *
     * @return list<Reference>
     */
    private function drawn(?string $icons): array
    {
        if ($icons === null || ! $this->files->isDirectory($icons)) {
            return [];
        }

        $references = [];

        foreach ($this->files->files($icons) as $file) {
            $name = $file->getFilename();

            if (! str_ends_with($name, '.blade.php')) {
                continue;
            }

            $name = substr($name, 0, -strlen('.blade.php'));

            if (IconName::isValid($name)) {
                $references[] = new Reference($icons.'/'.$file->getFilename(), 0, 1, Pattern::File, $name);
            }
        }

        usort($references, fn (Reference $a, Reference $b): int => strcmp((string) $a->name, (string) $b->name));

        return $references;
    }

    /**
     * Every PHP file under the paths, each once, sorted. A Blade view is a PHP
     * file, and so is a class that renders Blade from a string.
     *
     * @param  list<string>  $paths
     * @return list<string>
     */
    private function sources(array $paths, ?string $icons): array
    {
        $found = [];

        foreach ($paths as $path) {
            $path = $this->normalize($path);

            if ($this->files->isFile($path)) {
                $found[$path] = true;

                continue;
            }

            if (! $this->files->isDirectory($path)) {
                continue;
            }

            foreach ($this->files->allFiles($path) as $file) {
                $file = $this->normalize($file->getPathname());

                if (str_ends_with($file, '.php') && ! $this->skipped($file, $path, $icons)) {
                    $found[$file] = true;
                }
            }
        }

        $files = array_map(strval(...), array_keys($found));

        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * Whether a file found under a directory is one to leave out: an icon, or
     * something in a directory that holds nothing of the project's own.
     */
    private function skipped(string $file, string $directory, ?string $icons): bool
    {
        if ($icons !== null && str_starts_with($file, $icons.'/')) {
            return true;
        }

        $relative = substr($file, strlen($directory) + 1);

        foreach (self::SKIP as $skip) {
            if (str_starts_with($relative, $skip.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * A path with forward slashes and no trailing one, so paths compare the
     * same way on Windows.
     */
    private function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        return $path === '/' ? $path : rtrim($path, '/');
    }

    /**
     * PHP source with every comment blanked, as PHP's own tokenizer finds
     * them, so `//` in a string is not taken for one.
     */
    private static function withoutPhpComments(string $source): string
    {
        $offset = 0;

        foreach (token_get_all($source) as $token) {
            $text = is_array($token) ? $token[1] : $token;

            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $source = substr_replace($source, self::blank($text), $offset, strlen($text));
            }

            $offset += strlen($text);
        }

        return $source;
    }

    /**
     * Text with all but its line breaks turned to spaces, so what follows it
     * keeps its offset and its line.
     */
    private static function blank(string $text): string
    {
        return (string) preg_replace('/[^\n]/', ' ', $text);
    }
}
