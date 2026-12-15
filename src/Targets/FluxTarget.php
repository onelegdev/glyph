<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Targets;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;
use Onelegdev\Icons\IconName;
use Onelegdev\Icons\Mapping\Concept;
use Onelegdev\Icons\Sets\IconSet;
use Onelegdev\Icons\Sources\IconSource;

/**
 * Icons as Flux icon components, in `resources/views/flux/icon`.
 *
 * Flux registers that directory ahead of its own stubs, so `bell.blade.php`
 * there is what `<flux:icon.bell />`, `icon="bell"` and Flux's own components
 * render.
 *
 * Flux asks every icon for one of four variants, and its own components ask
 * for `micro`, `mini`, `outline` and `solid` without knowing which set drew
 * the icon. So every generated component answers all four, from any set, and
 * none of them throws: Flux's own Lucide stub throws on `solid`, which is a
 * page that breaks the day a Flux component asks for it.
 */
final class FluxTarget implements Target
{
    /**
     * Each variant: the size Flux renders it at, and the styles it reaches
     * for, in order.
     */
    private const array VARIANTS = [
        'outline' => [24, ['outline', 'solid']],
        'solid' => [24, ['solid', 'outline']],
        'mini' => [20, ['solid', 'outline']],
        'micro' => [16, ['solid', 'outline']],
    ];

    /**
     * How much heavier a stroke is drawn when a small variant shrinks a 24px
     * drawing, so it reads as the same weight. Flux draws Lucide's 2px stroke
     * at 2.25 for `mini` and 2.5 for `micro`.
     */
    private const array HEAVIER = ['mini' => 1.125, 'micro' => 1.25];

    public function __construct(
        private readonly Repository $config,
    ) {}

    public function directory(): string
    {
        $path = $this->config->get('icons.path');

        return is_string($path) && $path !== '' ? rtrim($path, '/') : resource_path('views/flux/icon');
    }

    public function path(string $name): string
    {
        // Whoever asks should have checked already. This is the last place a
        // name like `../welcome` could still step out of the directory.
        if (! IconName::isValid($name)) {
            throw new InvalidArgumentException("[{$name}] is not an icon name, so it has no file.");
        }

        return $this->directory().'/'.$name.'.blade.php';
    }

    public function lockPath(): string
    {
        return $this->directory().'/.icons.lock.json';
    }

    /**
     * @return array<string, array{path: string, size: int}>
     */
    public function cells(IconSet $set, IconSource $source, string $name): array
    {
        $cells = [];

        foreach (self::VARIANTS as $variant => [$size, $styles]) {
            $cell = $this->cell($set, $source, $name, $size, $styles);

            // Every variant falls back on the drawings `outline` reads, so a
            // name with no outline has no drawing at all.
            if ($cell === null) {
                return [];
            }

            $cells[$variant] = $cell;
        }

        return $cells;
    }

    /**
     * The drawing one variant reads.
     *
     * A drawing made for the variant's size comes first, in the style the
     * variant prefers: Heroicons draws `mini` and `micro` solid at 20 and 16px.
     * Otherwise the largest drawing there is. Below 24px that is the outline,
     * shrunk with a heavier stroke, the way Flux draws Lucide: a set that only
     * draws at 24px has no small solid icons, and mixing a filled `mini` with
     * stroked ones would look like two sets.
     *
     * @param  list<string>  $styles
     * @return array{path: string, size: int}|null
     */
    private function cell(IconSet $set, IconSource $source, string $name, int $size, array $styles): ?array
    {
        foreach ($styles as $style) {
            if ($set->draws($style, $size) && ($path = $this->first($source, $set->paths($style, $size, $name))) !== null) {
                return ['path' => $path, 'size' => $size];
            }
        }

        // Every size the style is drawn at, largest first, since a set that
        // declares a size need not draw every icon at it.
        foreach ($size < 24 ? ['outline', 'solid'] : $styles as $style) {
            foreach ($set->sizes($style) as $at) {
                if (($path = $this->first($source, $set->paths($style, $at, $name))) !== null) {
                    return ['path' => $path, 'size' => $at];
                }
            }
        }

        return null;
    }

    /**
     * The first candidate path the source has a drawing at.
     *
     * @param  list<string>  $paths
     */
    private function first(IconSource $source, array $paths): ?string
    {
        foreach ($paths as $path) {
            if ($source->has($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @param  array<string, array{path: string, size: int}>  $cells
     */
    public function render(IconSet $set, IconSource $source, array $cells, ?string $class = null): string
    {
        // The class reaches here through the map, which checks it. This is the
        // last place it could still end the @php block it is written into.
        if ($class !== null && ! Concept::classes($class)) {
            throw new InvalidArgumentException("[{$class}] is not a list of classes a component can be generated with.");
        }

        $drawings = [];

        foreach ($cells as $cell) {
            $drawings[$cell['path']] ??= Drawing::parse($source->get($cell['path']), $cell['path']);
        }

        [$strokes, $scaled] = $this->strokes($cells, $drawings);

        return implode("\n", [
            '@blaze(fold: true)',
            '',
            $this->header($set, $source),
            '',
            '@props([',
            "    'variant' => 'outline',",
            '])',
            '',
            '@php',
            "\$classes = Flux::classes('shrink-0')",
            ...($class === null ? [] : ["    ->add('".addcslashes($class, "'\\")."')"]),
            '    ->add(match ($variant) {',
            "        'mini' => '[:where(&)]:size-5',",
            "        'micro' => '[:where(&)]:size-4',",
            "        default => '[:where(&)]:size-6',",
            '    });',
            ...$strokes,
            '@endphp',
            '',
            $this->body($cells, $drawings, $scaled),
            '',
        ]);
    }

    /**
     * The stroke width each variant draws at, where a variant shrinks a stroked
     * drawing, and which drawings read it.
     *
     * Nothing when no variant shrinks a stroked drawing: a set that draws every
     * size itself (Heroicons) keeps the stroke its drawings state.
     *
     * @param  array<string, array{path: string, size: int}>  $cells
     * @param  array<string, Drawing>  $drawings
     * @return array{0: list<string>, 1: array<string, true>}
     */
    private function strokes(array $cells, array $drawings): array
    {
        $scaled = [];

        foreach ($cells as $variant => $cell) {
            if ($cell['size'] > self::VARIANTS[$variant][0] && $drawings[$cell['path']]->strokeWidth() !== null) {
                $scaled[$cell['path']] = true;
            }
        }

        $widths = [];

        foreach ($cells as $variant => $cell) {
            $width = $drawings[$cell['path']]->strokeWidth();

            if ($width !== null && isset($scaled[$cell['path']])) {
                $widths[$variant] = $cell['size'] > self::VARIANTS[$variant][0]
                    ? $width * (self::HEAVIER[$variant] ?? 1.0)
                    : $width;
            }
        }

        if ($widths === []) {
            return [[], $scaled];
        }

        $default = $widths['outline'] ?? array_values($widths)[0];

        $arms = [];

        foreach ($widths as $variant => $width) {
            if ($width !== $default) {
                $arms[] = "    '{$variant}' => ".self::number($width).',';
            }
        }

        return [[
            '',
            '$strokeWidth = match ($variant) {',
            ...$arms,
            '    default => '.self::number($default).',',
            '};',
        ], $scaled];
    }

    /**
     * One SVG per drawing, switched on the variant where there is more than
     * one, with the drawing `outline` reads as the fallthrough.
     *
     * Raw PHP rather than `@switch`, the way Flux writes its own icons, so the
     * arms compile to a `switch` verbatim and fold away when the variant is
     * static.
     *
     * @param  array<string, array{path: string, size: int}>  $cells
     * @param  array<string, Drawing>  $drawings
     * @param  array<string, true>  $scaled
     */
    private function body(array $cells, array $drawings, array $scaled): string
    {
        $fallthrough = $cells['outline']['path'];

        if (count($drawings) === 1) {
            return $this->svg($drawings[$fallthrough], isset($scaled[$fallthrough]));
        }

        $groups = [];

        foreach ($cells as $variant => $cell) {
            if ($cell['path'] !== $fallthrough) {
                $groups[$cell['path']][] = "case ('{$variant}'):";
            }
        }

        $out = [];

        foreach ($groups as $path => $labels) {
            $out[] = '<?php '.($out === [] ? 'switch ($variant): ' : 'break; ').implode(' ', $labels).' ?>';
            $out[] = $this->svg($drawings[$path], isset($scaled[$path]));
        }

        $out[] = '<?php break; default: ?>';
        $out[] = $this->svg($drawings[$fallthrough], isset($scaled[$fallthrough]));
        $out[] = '<?php endswitch; ?>';

        return implode("\n", $out);
    }

    /**
     * One drawing as the `<svg>` Flux expects: the attribute bag and size
     * classes first, then the drawing's own attributes, then what marks it as
     * a decorative icon.
     */
    private function svg(Drawing $drawing, bool $scaled): string
    {
        $attributes = $drawing->attributes;

        if ($scaled) {
            $attributes['stroke-width'] = '{{ $strokeWidth }}';
        }

        $open = ['<svg {{ $attributes->class($classes) }} data-flux-icon'];

        foreach ($attributes as $name => $value) {
            $open[] = $name.'="'.str_replace('"', '&quot;', $value).'"';
        }

        $open[] = 'aria-hidden="true" data-slot="icon">';

        return implode("\n", [implode(' ', $open), ...$drawing->lines, '</svg>']);
    }

    /**
     * Where the drawings came from, and that the file is generated.
     *
     * The licence notice has to be here: a component is a copy of somebody's
     * drawing, and the set's licence travels with it. The release makes the
     * file traceable on its own, without the lockfile beside it.
     */
    private function header(IconSet $set, IconSource $source): string
    {
        $version = $source->version();
        $origin = $set->npm ?? $set->repo;

        if ($version !== null && preg_match('/^[0-9a-f]{40}$/', $version) === 1) {
            $version = substr($version, 0, 12);
        }

        // The version can be the npm registry's answer, which nobody checked
        // the way the config's notice was.
        if ($version !== null && ! IconSet::comment($version)) {
            throw new InvalidArgumentException("[{$set->name}] is at version [{$version}], which cannot be written into a Blade comment.");
        }

        $parts = array_filter([
            $set->notice,
            $version !== null && $origin !== null ? "{$origin}@{$version}." : null,
            "Generated by onelegdev/icons; don't hand-edit.",
        ]);

        return '{{-- '.implode(' ', $parts).' --}}';
    }

    /**
     * A stroke width as PHP source: `2`, `2.25`, never `2.2500`.
     */
    private static function number(float $width): string
    {
        return rtrim(rtrim(number_format($width, 4, '.', ''), '0'), '.');
    }
}
