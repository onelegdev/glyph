<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Targets;

use DOMAttr;
use DOMCdataSection;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMProcessingInstruction;
use DOMText;
use InvalidArgumentException;

/**
 * One source SVG, read into what a generated component needs from it: the root
 * element's attributes and the markup inside it.
 *
 * The drawing ends up in a Blade file, which is compiled to PHP and rendered
 * on the application's pages. So the drawing is parsed as XML and written
 * again from the parsed tree, keeping only the elements and attributes that
 * draw something. Anything else (a script, an event handler, an Alpine or
 * Livewire directive, a style sheet, a link that leaves the drawing) is
 * refused rather than written, and what is written is checked once more for
 * anything Blade would run.
 */
final readonly class Drawing
{
    private const string SVG = 'http://www.w3.org/2000/svg';

    private const string XLINK = 'http://www.w3.org/1999/xlink';

    /**
     * Root attributes that say how a drawing is used rather than what it is.
     * The target supplies them.
     */
    private const array USAGE = ['width', 'height', 'class', 'aria-hidden', 'data-slot', 'focusable', 'role'];

    /**
     * The elements a drawing may hold. Text is kept only in a title or a
     * description.
     */
    private const array ELEMENTS = [
        'g', 'path', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'rect',
        'defs', 'clipPath', 'mask', 'linearGradient', 'radialGradient', 'stop', 'use',
        'title', 'desc',
    ];

    /**
     * The attributes a drawing may hold: geometry, paint, and what ties one
     * element to another.
     */
    private const array ATTRIBUTES = [
        // Identity and layout.
        'id', 'class', 'version', 'viewBox', 'preserveAspectRatio', 'transform',
        'x', 'y', 'width', 'height',
        // Shapes.
        'd', 'points', 'pathLength', 'cx', 'cy', 'r', 'rx', 'ry', 'x1', 'y1', 'x2', 'y2',
        // Paint.
        'fill', 'fill-rule', 'fill-opacity', 'clip-rule', 'clip-path', 'mask', 'opacity', 'color',
        'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit',
        'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity',
        'display', 'visibility', 'vector-effect', 'shape-rendering', 'paint-order',
        // Clips, masks and gradients.
        'clipPathUnits', 'maskUnits', 'maskContentUnits',
        'gradientUnits', 'gradientTransform', 'spreadMethod', 'fx', 'fy', 'fr',
        'offset', 'stop-color', 'stop-opacity',
        // A reference to another element of the same drawing.
        'href',
    ];

    /**
     * What Blade would run, and what to call it when it is found.
     */
    private const array BLADE = [
        '/<\?/' => 'a PHP tag',
        '/\{\{|\{!!/' => 'Blade output',
        '/@[A-Za-z_]/' => 'a Blade directive',
    ];

    /**
     * @param  array<string, string>  $attributes  The root element's attributes, in source order, escaped for a double-quoted attribute.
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
        // Only the root element is read. What comes before it (an XML
        // declaration, a doctype with its entities) is left behind.
        if (preg_match('/<svg\b.*<\/svg\s*>|<svg\b[^>]*\/>/si', $svg, $matches) !== 1) {
            throw new InvalidArgumentException("[{$label}] is not an SVG.");
        }

        $root = self::load($matches[0], $label);

        $attributes = [];

        if ($root->namespaceURI === self::SVG) {
            $attributes['xmlns'] = self::SVG;
        }

        if ($root->getAttribute('xmlns:xlink') === self::XLINK) {
            $attributes['xmlns:xlink'] = self::XLINK;
        }

        $attributes += self::attributes($root, $label, self::USAGE);

        // The tree does not keep namespace declarations in line with the
        // other attributes, so the source decides the order, and a drawing
        // gives the same file it gave before.
        preg_match('/^<svg\b([^>]*)>/i', $matches[0], $open);
        preg_match_all('/([^\s=\/>]+)\s*=/', $open[1] ?? '', $names);
        $order = array_flip($names[1]);

        uksort($attributes, fn (string $a, string $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        // A root that says nothing about paint is filled black by default,
        // which no icon wants: Material Symbols ships its drawings that way.
        if (! isset($attributes['fill']) && ! isset($attributes['stroke'])) {
            $attributes['fill'] = 'currentColor';
        }

        $lines = self::children($root, 1, $label);

        $written = implode(' ', array_map(
            fn (string $name, string $value): string => "{$name}=\"{$value}\"",
            array_keys($attributes),
            $attributes,
        ))."\n".implode("\n", $lines);

        foreach (self::BLADE as $pattern => $what) {
            if (preg_match($pattern, $written) === 1) {
                self::refuse($label, $what);
            }
        }

        return new self($attributes, $lines);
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
     * The root element, parsed as XML without reaching the network or
     * expanding entities.
     */
    private static function load(string $svg, string $label): DOMElement
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadXML($svg, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $root = $document->documentElement;

        if (! $loaded || $root === null || $root->localName !== 'svg' || ! in_array($root->namespaceURI, [null, self::SVG], true)) {
            throw new InvalidArgumentException("[{$label}] is not an SVG that can be read as XML.");
        }

        return $root;
    }

    /**
     * An element's attributes, each checked against what a drawing may hold
     * and escaped for a double-quoted attribute.
     *
     * @param  list<string>  $skip  Attributes to leave out rather than check.
     * @return array<string, string>
     */
    private static function attributes(DOMElement $element, string $label, array $skip = []): array
    {
        $attributes = [];

        /** @var DOMAttr $attribute */
        foreach ($element->attributes as $attribute) {
            if ($attribute->namespaceURI === null && in_array(strtolower($attribute->name), $skip, true)) {
                continue;
            }

            $name = self::attributeName($attribute, $element, $label);
            $value = $attribute->value;

            // Paint and masks are read as CSS, where `\72` is an `r`, so a
            // backslash can spell a `url()` the check below never sees. No
            // drawing in any shipped set holds one.
            if (str_contains($value, '\\')) {
                self::refuse($label, "a backslash in the [{$name}] attribute, which CSS reads as an escape");
            }

            if ($name === 'href' && preg_match('/^#[A-Za-z_][\w.-]*$/', $value) !== 1) {
                self::refuse($label, "a link to [{$value}], which is not part of the drawing");
            }

            if (preg_match('/url\s*\(/i', $value) === 1 && preg_match('/^url\(#[A-Za-z_][\w.-]*\)$/', trim($value)) !== 1) {
                self::refuse($label, "a reference to [{$value}], which is not part of the drawing");
            }

            $attributes[$name] = htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        }

        return $attributes;
    }

    /**
     * The name an attribute is written under, if the drawing may hold it.
     */
    private static function attributeName(DOMAttr $attribute, DOMElement $element, string $label): string
    {
        $name = match ($attribute->namespaceURI) {
            null => $attribute->name,
            self::XLINK => $attribute->localName === 'href' ? 'href' : null,
            'http://www.w3.org/XML/1998/namespace' => $attribute->localName === 'space' ? 'xml:space' : null,
            default => null,
        };

        if ($name === 'xml:space' || in_array($name, self::ATTRIBUTES, true)) {
            return $name;
        }

        self::refuse($label, "the [{$attribute->nodeName}] attribute on <{$element->localName}>, which is not part of a drawing");
    }

    /**
     * An element's children, one tag per line and indented by depth.
     *
     * An element with nothing in it is written self-closing, so `<path …></path>`
     * and `<path …/>` give the same file, and a tag broken across lines is put
     * on one. A title or description keeps its text on the same line.
     *
     * @return list<string>
     */
    private static function children(DOMElement $parent, int $depth, string $label): array
    {
        $lines = [];
        $indent = str_repeat('    ', $depth);

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMComment || self::isBlank($node)) {
                continue;
            }

            if (! $node instanceof DOMElement) {
                self::refuse($label, match (true) {
                    $node instanceof DOMText => 'text outside a title',
                    $node instanceof DOMProcessingInstruction && strtolower($node->target) === 'php' => 'a PHP tag',
                    default => 'a processing instruction',
                });
            }

            $name = $node->localName ?? '';

            if (! in_array($node->namespaceURI, [null, self::SVG], true) || ! in_array($name, self::ELEMENTS, true)) {
                self::refuse($label, "a <{$node->nodeName}> element, which is not part of a drawing");
            }

            $open = implode('', array_map(
                fn (string $name, string $value): string => " {$name}=\"{$value}\"",
                array_keys($attributes = self::attributes($node, $label)),
                $attributes,
            ));

            if (in_array($name, ['title', 'desc'], true)) {
                $lines[] = "{$indent}<{$name}{$open}>".self::text($node, $label)."</{$name}>";

                continue;
            }

            $inside = self::children($node, $depth + 1, $label);

            if ($inside === []) {
                $lines[] = "{$indent}<{$name}{$open}/>";

                continue;
            }

            array_push($lines, "{$indent}<{$name}{$open}>", ...$inside);
            $lines[] = "{$indent}</{$name}>";
        }

        return $lines;
    }

    /**
     * The text of a title or description, on one line and escaped.
     */
    private static function text(DOMElement $element, string $label): string
    {
        foreach ($element->childNodes as $node) {
            if (! $node instanceof DOMText && ! $node instanceof DOMComment) {
                self::refuse($label, "markup inside a <{$element->localName}>");
            }
        }

        $text = trim((string) preg_replace('/\s+/', ' ', $element->textContent));

        return htmlspecialchars($text, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }

    private static function isBlank(DOMNode $node): bool
    {
        return $node instanceof DOMText && ! $node instanceof DOMCdataSection && trim($node->data) === '';
    }

    private static function refuse(string $label, string $what): never
    {
        throw new InvalidArgumentException("[{$label}] holds {$what}, so it was not written.");
    }
}
