<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Targets;

use InvalidArgumentException;

/**
 * One source SVG, read into what a generated component needs from it: the root
 * element's attributes and the markup inside it.
 *
 * The drawing ends up in a Blade file, which is compiled to PHP and rendered
 * on the application's pages. So anything that Blade or a browser would run
 * (a PHP tag, Blade syntax, a component tag, a script, an event handler) is
 * refused here rather than written.
 */
final readonly class Drawing
{
    /**
     * Root attributes that say how a drawing is used rather than what it is.
     * The target supplies them.
     */
    private const array USAGE = ['width', 'height', 'class', 'aria-hidden', 'data-slot', 'focusable', 'role'];

    /**
     * What may not appear in a drawing, and what to call it when it does.
     */
    private const array UNSAFE = [
        '/<\?/' => 'a PHP tag',
        '/\{\{|\{!!/' => 'Blade output',
        '/@[A-Za-z_]/' => 'a Blade directive',
        '/<\/?(x[-:]|flux:|livewire:)/i' => 'a component tag',
        '/<script\b/i' => 'a script',
        '/<foreignObject\b/i' => 'foreign content',
        '/(^|\s)on[a-z]+\s*=/i' => 'an event handler',
        '/javascript:/i' => 'a javascript: link',
    ];

    /**
     * @param  array<string, string>  $attributes  The root element's attributes, in source order.
     * @param  list<string>  $lines  The markup inside the root, one tag per line, indented by depth.
     */
    private function __construct(
        public array $attributes,
        public array $lines,
    ) {}

    /**
     * @param  string  $label  What to call the drawing in an error, usually its path in the set.
     */
    public static function parse(string $svg, string $label): self
    {
        if (preg_match('/<svg\b([^>]*)>(.*)<\/svg>/si', $svg, $matches) !== 1) {
            throw new InvalidArgumentException("[{$label}] is not an SVG.");
        }

        $attributes = self::attributes($matches[1]);
        $body = (string) preg_replace('/<!--.*?-->/s', '', $matches[2]);

        $written = implode(' ', array_map(
            fn (string $name, string $value): string => "{$name}=\"{$value}\"",
            array_keys($attributes),
            $attributes,
        )).' '.$body;

        foreach (self::UNSAFE as $pattern => $what) {
            if (preg_match($pattern, $written) === 1) {
                throw new InvalidArgumentException("[{$label}] holds {$what}, which would run once written into a Blade file, so it was not written.");
            }
        }

        // A root that says nothing about paint is filled black by default,
        // which no icon wants: Material Symbols ships its drawings that way.
        if (! isset($attributes['fill']) && ! isset($attributes['stroke'])) {
            $attributes['fill'] = 'currentColor';
        }

        return new self($attributes, self::lines($body));
    }

    /**
     * The width the drawing's strokes are drawn at, if its root states one.
     */
    public function strokeWidth(): ?float
    {
        $width = $this->attributes['stroke-width'] ?? null;

        return $width !== null && is_numeric($width) ? (float) $width : null;
    }

    /**
     * The root's attributes, minus the ones that describe how it is used.
     *
     * @return array<string, string>
     */
    private static function attributes(string $source): array
    {
        preg_match_all('/([^\s=\/>]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $source, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        $attributes = [];

        foreach ($matches as [, $name, $double, $single]) {
            if (! in_array(strtolower($name), self::USAGE, true)) {
                $attributes[$name] = $double ?? $single ?? '';
            }
        }

        return $attributes;
    }

    /**
     * The markup inside the root, one tag per line and indented by depth.
     *
     * Only the whitespace changes. An element with nothing in it is written
     * self-closing, so `<path …></path>` and `<path …/>` give the same file,
     * and a tag broken across lines is put on one.
     *
     * @return list<string>
     */
    private static function lines(string $body): array
    {
        $body = (string) preg_replace('/<([\w:-]+)(\s[^<>]*?)?\s*>\s*<\/\1\s*>/', '<$1$2/>', $body);

        $tokens = preg_split('/(<[^>]+>)/', $body, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];

        $lines = [];
        $depth = 1;

        foreach ($tokens as $token) {
            $token = trim((string) preg_replace('/\s+/', ' ', $token));

            if ($token === '') {
                continue;
            }

            if (str_starts_with($token, '</')) {
                $depth = max(1, $depth - 1);
            }

            $token = (string) preg_replace('/\s*\/>$/', '/>', $token);

            $lines[] = str_repeat('    ', $depth).$token;

            if (str_starts_with($token, '<') && ! str_starts_with($token, '</') && ! str_ends_with($token, '/>')) {
                $depth++;
            }
        }

        return $lines;
    }
}
