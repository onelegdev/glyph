<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Migration;

use Onelegdev\Glyph\Mapping\Concept;
use Onelegdev\Glyph\Mapping\IconMap;
use Onelegdev\Glyph\Scanning\Classifier;
use Onelegdev\Glyph\Scanning\FluxInternals;
use Onelegdev\Glyph\Scanning\Pattern;
use Onelegdev\Glyph\Scanning\Reference;
use Onelegdev\Glyph\Sets\Manifest;

/**
 * What moving a project to another set takes, worked out before anything is
 * changed, so it can be shown first.
 *
 * Every name the project's code writes is carried to the target set: by the
 * map, or where the map does not say, by a name the target set also draws,
 * which is a guess until somebody accepts it. Each place the name is written
 * out is rewritten to the target's name, and the target's icon is generated.
 * Where the target set has nothing for it, but Flux draws the same icon as a
 * Heroicon, the name is rewritten to the Heroicon's, and Flux draws it.
 *
 * Every name Flux asks for inside its own components is generated from the
 * target set under the name Flux asks for: Lucide's `x` written as `x-mark`.
 * Flux reads the application's icons ahead of its own, so that is the one way
 * to reach them short of publishing Flux's components.
 *
 * Icon files this package wrote for names the migration rewrites away are
 * removed once nothing uses them.
 */
final readonly class MigrationPlan
{
    /**
     * @param  array<string, Change>  $changes  Every name the project's code writes, by name.
     * @param  array<string, Change>  $flux  Every name the application's Flux packages ask for inside their own components, by name.
     * @param  array<string, IconFile>  $files  Every icon file the migrated project needs, by name.
     * @param  list<string>  $removals  Icon files this package wrote for names the migration rewrites away.
     * @param  list<string>  $unused  Icon files of names the migration rewrites away, which this package did not write and leaves.
     * @param  array<string, list<Edit>>  $edits  The names to rewrite, by file.
     * @param  list<Reference>  $dynamic  The references an expression or an array makes, which are reported rather than rewritten.
     * @param  list<string>  $conflicts  Icon files that would have to draw two different icons.
     */
    private function __construct(
        public string $to,
        public ?string $from,
        public bool $shadowOnly,
        public array $changes,
        public array $flux,
        public array $files,
        public array $removals,
        public array $unused,
        public array $edits,
        public array $dynamic,
        public array $conflicts,
    ) {}

    /**
     * Work out the migration of a project's references to a set.
     *
     * @param  list<Reference>  $references  Classified, as the scanner found them with the icon directory.
     * @param  Manifest|null  $manifest  The target set's, which guesses are read from.
     * @param  string|null  $from  The one set to migrate from, leaving names from any other.
     * @param  bool  $shadowOnly  Rewrite nothing, and draw the target's icons under the names the project writes.
     * @param  bool  $acceptGuesses  Migrate a name the map does not know to the target's icon by the same name.
     */
    public static function make(
        array $references,
        string $to,
        IconMap $map,
        Classifier $classifier,
        FluxInternals $flux,
        ?Manifest $manifest = null,
        ?string $from = null,
        bool $shadowOnly = false,
        bool $acceptGuesses = false,
    ): self {
        /** @var array<string, list<Reference>> $byName */
        $byName = [];
        $present = [];
        $dynamic = [];

        foreach ($references as $reference) {
            if ($reference->pattern === Pattern::File) {
                $present[(string) $reference->name] = true;

                continue;
            }

            if ($reference->dynamic()) {
                $dynamic[] = $reference;
            }

            if ($reference->name !== null) {
                $byName[$reference->name][] = $reference;
            }
        }

        ksort($byName, SORT_STRING);

        $changes = [];

        foreach ($byName as $name => $named) {
            $name = (string) $name;
            $set = $named[0]->set ?? $classifier->classify($name);

            [$status, $target, $concept] = self::carry($name, $set, $to, $from, $map, $classifier, $flux, $manifest, $shadowOnly);

            $changes[$name] = new Change(
                $name,
                $set,
                $status,
                $target,
                $concept,
                $status === Status::Mapped || $status === Status::Flux || ($status === Status::Guess && $acceptGuesses),
                $named,
            );
        }

        $fluxChanges = self::flux($to, $from, $map, $classifier, $flux);

        // What each icon file has to draw: Flux's names first, then the
        // project's.
        $needs = [];
        $conflicts = [];

        foreach ($fluxChanges as $change) {
            if ($change->migrates && $change->target !== null) {
                self::need($needs, $conflicts, $change->name, $change->target, $change->concept?->class, true, $change->status === Status::Flux);
            }
        }

        foreach ($changes as $change) {
            if ($change->migrates && $change->target !== null) {
                self::need($needs, $conflicts, $shadowOnly ? $change->name : $change->target, $change->target, $change->concept?->class, false, $change->status === Status::Flux);
            }
        }

        $files = [];

        foreach ($needs as $name => [$drawing, $class, $forFlux, $byFlux]) {
            $name = (string) $name;

            // Drawn by Flux, the file is what a move to Heroicons makes it.
            [$action, $replaces] = self::action($name, $drawing, $byFlux ? Classifier::FLUX_SET : $to, $classifier, $flux);

            $files[$name] = new IconFile($name, $drawing, $class, $forFlux, $action, $replaces);
        }

        ksort($files, SORT_STRING);

        [$removals, $unused] = self::leftover($present, $changes, $needs, $shadowOnly, $classifier);

        return new self(
            $to,
            $from,
            $shadowOnly,
            $changes,
            $fluxChanges,
            $files,
            $removals,
            $unused,
            $shadowOnly ? [] : self::edits($changes),
            $dynamic,
            $conflicts,
        );
    }

    /**
     * What one name the project writes becomes in the target set.
     *
     * @return array{0: Status, 1: string|null, 2: Concept|null}
     */
    private static function carry(string $name, string $set, string $to, ?string $from, IconMap $map, Classifier $classifier, FluxInternals $flux, ?Manifest $manifest, bool $shadowOnly): array
    {
        // The set's own name for it: Lucide's `house`, where this package drew
        // it as `home` because a migration rewrote nothing.
        $drawing = $classifier->drawing($name);

        // Somebody's own drawing: a name the scanner reads as Flux's, but drawn
        // by a file of the application's that credits no set.
        if ($set === Classifier::CUSTOM || ($classifier->drawnBy($name) === 'app' && $classifier->credited($name) === null)) {
            return [Status::Custom, null, null];
        }

        if ($set === $to) {
            return $drawing === $name
                ? [Status::Unchanged, null, $map->concept($to, $name)]
                : [Status::Mapped, $drawing, $map->concept($to, $drawing)];
        }

        if ($from !== null && $set !== $from) {
            return [Status::Skipped, null, $map->concept($set, $drawing)];
        }

        $concept = $map->concept($set, $drawing);
        $target = $concept?->name($to);

        if ($target !== null) {
            return [Status::Mapped, $target, $concept];
        }

        if ($concept?->lacks($to) === true) {
            return self::missing($name, $set, $to, $concept, $flux, $shadowOnly);
        }

        $guess = $manifest?->resolve($drawing);

        return $guess === null ? self::missing($name, $set, $to, $concept, $flux, $shadowOnly) : [Status::Guess, $guess, $concept];
    }

    /**
     * What becomes of a name the target set has nothing for.
     *
     * Flux draws every Heroicon, so a name of another set is rewritten to the
     * Heroicon that stands for the same thing, which Flux draws: Bootstrap
     * draws no spinner, so Lucide's `loader-circle` becomes Flux's `loading`
     * rather than going on drawing the set the project is leaving. Drawn
     * under the name the project writes, with `--shadow-only`, that works only
     * where the two names are one, since Flux draws a Heroicon by its own.
     *
     * @return array{0: Status, 1: string|null, 2: Concept|null}
     */
    private static function missing(string $name, string $set, string $to, ?Concept $concept, FluxInternals $flux, bool $shadowOnly): array
    {
        $heroicon = $concept?->name(Classifier::FLUX_SET);

        $flies = $heroicon !== null
            && ! in_array($set, [$to, Classifier::FLUX_SET, Classifier::CUSTOM], true)
            && in_array($heroicon, $flux->icons(), true)
            && (! $shadowOnly || $heroicon === $name);

        return $flies ? [Status::Flux, $heroicon, $concept] : [Status::Missing, null, $concept];
    }

    /**
     * What each name Flux asks for inside its own components becomes: the
     * target set's icon, drawn under the Heroicons name Flux asks for.
     *
     * @return array<string, Change>
     */
    private static function flux(string $to, ?string $from, IconMap $map, Classifier $classifier, FluxInternals $flux): array
    {
        $changes = [];

        foreach ($map->concepts() as $concept) {
            $name = $concept->name(Classifier::FLUX_SET);

            if ($name === null || array_intersect($concept->usedBy, $flux->packages()) === []) {
                continue;
            }

            $set = $classifier->classify($name);
            $target = $concept->name($to);

            [$status, $target] = match (true) {
                $from !== null && $set !== $from && $set !== $to => [Status::Skipped, $target],
                $target === null => self::missing($name, $set, $to, $concept, $flux, false),
                default => [Status::Mapped, $target],
            };

            $changes[$name] = new Change($name, $set, $status, $target, $concept, $status === Status::Mapped || $status === Status::Flux);
        }

        ksort($changes, SORT_STRING);

        return $changes;
    }

    /**
     * Record that an icon file has to draw something, and where it would have
     * to draw two things at once.
     *
     * @param  array<string, array{0: string, 1: string|null, 2: bool, 3: bool}>  $needs
     * @param  list<string>  $conflicts
     * @param  bool  $byFlux  Whether Flux draws it, as a Heroicon, rather than the target set.
     */
    private static function need(array &$needs, array &$conflicts, string $name, string $drawing, ?string $class, bool $forFlux, bool $byFlux): void
    {
        $had = $needs[$name] ?? null;

        if ($had === null) {
            $needs[$name] = [$drawing, $class, $forFlux, $byFlux];

            return;
        }

        if ($had[0] !== $drawing || $had[3] !== $byFlux) {
            $draws = fn (string $drawing, bool $byFlux): string => $byFlux ? "Flux's {$drawing}" : $drawing;

            $conflicts[] = "[{$name}] would have to draw both [{$draws($had[0], $had[3])}] and [{$draws($drawing, $byFlux)}]. Give one of them another name in [glyph.map].";

            return;
        }

        $needs[$name] = [$drawing, $had[1] ?? $class, $had[2] || $forFlux, $byFlux];
    }

    /**
     * What it takes for one icon file to draw what the migration needs.
     *
     * A file nobody credits is somebody's own drawing, and is kept whatever
     * it draws. A file of another set is generated over: one this package
     * wrote, or one `flux:icon` wrote, which throws when Flux asks for `solid`.
     * Moving to Heroicons, Flux draws the icon itself once nothing is in the
     * way.
     *
     * @return array{0: string, 1: string|null}
     */
    private static function action(string $name, string $drawing, string $to, Classifier $classifier, FluxInternals $flux): array
    {
        $exists = $classifier->drawnBy($name) === 'app';
        $credited = $classifier->credited($name);

        if ($exists && $credited === null) {
            return [IconFile::KEEP, null];
        }

        $current = $credited === $to && $classifier->drawing($name) === $drawing;

        if ($to === Classifier::FLUX_SET && $name === $drawing && in_array($name, $flux->icons(), true)) {
            return match (true) {
                ! $exists => [IconFile::FLUX, null],
                $current => [IconFile::CURRENT, null],
                default => [IconFile::REMOVE, $credited],
            };
        }

        return match (true) {
            ! $exists => [IconFile::WRITE, null],
            $current && $classifier->written($name) => [IconFile::CURRENT, null],
            default => [IconFile::REPLACE, $credited],
        };
    }

    /**
     * The icon files of names the migration rewrites away, which nothing uses
     * once it has. Those this package wrote are removed; the others are
     * reported and kept.
     *
     * Only those: a file nothing seemed to use before is left, since the
     * scanner cannot see every way a name reaches Flux, like a component of
     * the project's own that hands its `icon` on.
     *
     * @param  array<string, true>  $present
     * @param  array<string, Change>  $changes
     * @param  array<string, mixed>  $needs
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function leftover(array $present, array $changes, array $needs, bool $shadowOnly, Classifier $classifier): array
    {
        $removals = [];
        $unused = [];

        foreach ($changes as $name => $change) {
            // Still written somewhere, in an expression nobody but a person
            // can change, or still drawn under this name.
            if ($shadowOnly || ! $change->renames() || $change->dynamic() > 0 || isset($needs[$name]) || ! isset($present[$name])) {
                continue;
            }

            if ($classifier->written($name)) {
                $removals[] = $name;
            } else {
                $unused[] = $name;
            }
        }

        return [$removals, $unused];
    }

    /**
     * Every place a migrated name is written out, by file.
     *
     * @param  array<string, Change>  $changes
     * @return array<string, list<Edit>>
     */
    private static function edits(array $changes): array
    {
        $edits = [];

        foreach ($changes as $change) {
            if (! $change->renames()) {
                continue;
            }

            foreach ($change->references as $reference) {
                if (! $reference->dynamic()) {
                    $edits[$reference->file][] = new Edit($reference->file, $reference->offset, $reference->line, $change->name, (string) $change->target);
                }
            }
        }

        ksort($edits, SORT_STRING);

        foreach ($edits as $file => $list) {
            usort($list, fn (Edit $a, Edit $b): int => $a->offset <=> $b->offset);

            $edits[$file] = $list;
        }

        return $edits;
    }

    /**
     * The icon files the migration writes.
     *
     * @return list<IconFile>
     */
    public function generated(): array
    {
        return array_values(array_filter($this->files, fn (IconFile $file): bool => $file->generates()));
    }

    /**
     * The icon files the migration removes: those this package wrote that
     * nothing uses, and those in the way of the icons Flux draws itself.
     *
     * @return list<string>
     */
    public function removed(): array
    {
        $removed = $this->removals;

        foreach ($this->files as $file) {
            if ($file->action === IconFile::REMOVE) {
                $removed[] = $file->name;
            }
        }

        sort($removed, SORT_STRING);

        return $removed;
    }

    /**
     * How many places the migration rewrites.
     */
    public function rewrites(): int
    {
        return array_sum(array_map(count(...), $this->edits));
    }

    /**
     * Whether the migration would change nothing at all.
     */
    public function isEmpty(): bool
    {
        return $this->edits === [] && $this->generated() === [] && $this->removed() === [];
    }
}
