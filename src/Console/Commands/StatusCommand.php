<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Onelegdev\Icons\Console\Commands\Concerns\ReadsLockfile;
use Onelegdev\Icons\Lockfile;
use Onelegdev\Icons\Mapping\IconMap;
use Onelegdev\Icons\Sets\IconSet;
use Onelegdev\Icons\Sets\SetRepository;
use Onelegdev\Icons\Sources\IconSource;
use Onelegdev\Icons\Targets\Target;
use RuntimeException;

/**
 * Report which generated icons have been redrawn upstream, and regenerate
 * them on request.
 *
 * The lockfile records the drawings each icon was generated from, which is
 * what tells the case worth acting on from the ordinary one. A component that
 * differs from today's drawing may have been edited by hand, or the set may
 * have moved under it; without the record the two look the same, and only the
 * second is a reason to regenerate.
 *
 * Upstream is the release each set pins now, or `--ref`, so bumping a pin and
 * running this says what the bump redraws.
 *
 * @phpstan-import-type Entry from Lockfile
 */
class StatusCommand extends Command
{
    use ReadsLockfile;

    private const string UNCHANGED = 'unchanged';

    private const string REDRAWN = 'redrawn';

    private const string RENAMED = 'renamed';

    private const string DROPPED = 'dropped';

    private const string GONE = 'gone';

    private const string UNCHECKED = 'unchecked';

    protected $signature = 'icons:status
        {--set= : Check only the icons drawn from this set}
        {--from= : A directory of SVGs to compare against instead of fetching the set}
        {--ref= : The version or ref to compare against instead of the one the set pins}
        {--offline : Read only what is already cached, and fail rather than fetch}
        {--update : Regenerate every icon that was redrawn or renamed upstream}';

    protected $description = 'Report which generated icons have been redrawn upstream, and regenerate them with --update';

    /**
     * How many icons this run found in each state.
     *
     * @var array<string, int>
     */
    private array $counts = [];

    private int $updated = 0;

    /**
     * The map, read once a run for the classes a concept's icon needs.
     */
    private ?IconMap $map = null;

    public function handle(SetRepository $sets, Target $target, Filesystem $files): int
    {
        $this->counts = [];
        $this->updated = 0;
        $this->map = null;

        $lock = $this->readLockfile($files, $target);

        try {
            $groups = $this->groups($lock, $sets);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($groups === []) {
            $this->components->info('No icons have been generated into '.$target->directory().'.');

            return self::SUCCESS;
        }

        $status = self::SUCCESS;

        foreach ($groups as $set => $icons) {
            if (! $this->report($set, $icons, $sets, $target, $files, $lock)) {
                $status = self::FAILURE;
            }
        }

        if ($this->updated > 0 || ($this->option('update') && ($this->counts[self::GONE] ?? 0) > 0)) {
            $lock->save();
        }

        if ($this->updated > 0 && $this->callSilently('view:clear') !== self::SUCCESS) {
            $this->components->warn('The compiled views could not be cleared. Run `php artisan view:clear`, or what renders may still be the old icons.');
        }

        $this->summary($target);

        return $status;
    }

    /**
     * The icons the lockfile records, grouped by the set each was drawn from,
     * and only `--set`'s where it is given.
     *
     * A directory or ref belongs to one set, so `--from` and `--ref` need
     * `--set` where the icons come from more than one.
     *
     * @return array<string, array<string, Entry>>
     */
    private function groups(Lockfile $lock, SetRepository $sets): array
    {
        $only = $this->text('set');

        if ($only !== null && ! $sets->has($only)) {
            throw new InvalidArgumentException("--set names [{$only}], which is not configured in [icons.sets].");
        }

        $groups = [];

        foreach ($lock->all() as $name => $entry) {
            if ($only === null || $entry['set'] === $only) {
                $groups[$entry['set']][$name] = $entry;
            }
        }

        ksort($groups, SORT_STRING);

        foreach (['from', 'ref'] as $option) {
            if ($only === null && $this->text($option) !== null && count($groups) > 1) {
                throw new InvalidArgumentException('The icons come from ['.implode('], [', array_keys($groups))."], and --{$option} is read as one of them. Name it with --set.");
            }
        }

        return array_map(function (array $icons): array {
            ksort($icons, SORT_STRING);

            return $icons;
        }, $groups);
    }

    /**
     * Report on the icons drawn from one set, updating them with `--update`,
     * and say whether the set could be checked.
     *
     * @param  array<string, Entry>  $icons
     */
    private function report(string $name, array $icons, SetRepository $sets, Target $target, Filesystem $files, Lockfile $lock): bool
    {
        $this->newLine();

        if (! $sets->has($name)) {
            $this->components->twoColumnDetail("<options=bold>{$name}</>", '<fg=yellow>not configured, not checked</>');

            $this->count(self::UNCHECKED, count($icons));

            return true;
        }

        $from = $this->text('from');

        // An icon read from a directory records no release, and nothing says
        // which directory it was. The set's own release is not what it came
        // from, so it is compared only against a directory named for it.
        if ($from === null) {
            $read = array_filter($icons, fn (array $entry): bool => ! isset($entry['version']));

            foreach (array_keys($read) as $icon) {
                $this->components->twoColumnDetail($this->label((string) $icon, $read[$icon]), '<fg=gray>read from a directory, check it with --set and --from</>');
            }

            $this->count(self::UNCHECKED, count($read));

            $icons = array_diff_key($icons, $read);

            if ($icons === []) {
                return true;
            }
        }

        try {
            $set = $sets->get($name);
            $source = $sets->source($set, $from, $this->text('ref'), (bool) $this->option('offline'));
            $against = $source->version() ?? 'a directory';

            $this->guardRelease($lock, $set, $source);
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->components->twoColumnDetail("<options=bold>{$name}</>", '<fg=red>not checked</>');
            $this->components->error($e->getMessage());

            $this->count(self::UNCHECKED, count($icons));

            return false;
        }

        $this->components->twoColumnDetail("<options=bold>{$name}</>", "<fg=gray>against {$against}</>");

        $left = count($icons);

        try {
            foreach ($icons as $icon => $entry) {
                $this->check((string) $icon, $entry, $set, $source, $sets, $target, $files, $lock);

                $left--;
            }
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->components->error($e->getMessage());

            $this->count(self::UNCHECKED, $left);

            return false;
        }

        return true;
    }

    /**
     * How one recorded icon stands against the set as it is now, regenerated
     * first with `--update` where the set has moved.
     *
     * @param  Entry  $entry
     */
    private function check(string $icon, array $entry, IconSet $set, IconSource $source, SetRepository $sets, Target $target, Filesystem $files, Lockfile $lock): void
    {
        $drawing = $entry['name'] ?? $icon;
        $label = $this->label($icon, $entry);

        if (! $files->exists($target->path($icon))) {
            $this->count(self::GONE);

            if ($this->option('update')) {
                $lock->forget($icon);
            }

            $this->components->twoColumnDetail($label, $this->option('update') ? '<fg=gray>gone, forgotten</>' : '<fg=gray>gone</>');

            return;
        }

        $cells = $target->cells($set, $source, $drawing);
        $state = self::REDRAWN;

        // A name the release has dropped, read through the manifest to the
        // icon it became, and only where the release draws that.
        if ($cells === []) {
            $now = $sets->manifest($set->name)?->resolve($drawing);
            $cells = $now === null || $now === $drawing ? [] : $target->cells($set, $source, $now);

            if ($now === null || $cells === []) {
                $this->count(self::DROPPED);

                $this->components->twoColumnDetail($label, '<fg=red>no longer in the set, kept</>');

                return;
            }

            [$drawing, $state] = [$now, self::RENAMED];
        }

        $digest = Lockfile::digest($source, $cells);

        if ($state === self::REDRAWN && $digest === $entry['digest']) {
            $this->count(self::UNCHANGED);

            $this->components->twoColumnDetail($label, '<fg=green>unchanged</>');

            return;
        }

        $this->count($state);

        $said = $state === self::RENAMED ? "renamed upstream to [{$drawing}]" : 'redrawn upstream';

        if (! $this->option('update')) {
            $this->components->twoColumnDetail($label, "<fg=yellow>{$said}</>");

            return;
        }

        $this->map ??= $this->laravel->make(IconMap::class);

        $files->put($target->path($icon), $target->render($set, $source, $cells, $this->map->concept($set->name, $drawing)?->class));

        $lock->put($icon, $set->name, $source->version(), $digest, $drawing, $source->commit());

        $this->updated++;

        $this->components->twoColumnDetail($label, "<fg=green>{$said}, regenerated</>");
    }

    /**
     * Say what this run found, and what to do about it.
     */
    private function summary(Target $target): void
    {
        $this->newLine();

        $changed = ($this->counts[self::REDRAWN] ?? 0) + ($this->counts[self::RENAMED] ?? 0);
        $dropped = $this->counts[self::DROPPED] ?? 0;
        $unchecked = $this->counts[self::UNCHECKED] ?? 0;

        if ($this->updated > 0) {
            $this->components->info("{$this->updated} icon(s) regenerated in {$target->directory()}.");
        } elseif ($changed > 0) {
            $this->components->warn("{$changed} icon(s) changed upstream. Run this again with --update to regenerate them under the names they have now.");
        }

        if ($dropped > 0) {
            $this->components->warn("{$dropped} icon(s) are no longer in their set at this release, and were kept as they are. Replace them, or pin the release they came from.");
        }

        // Never a clean bill of health for icons nobody looked at.
        if ($unchecked > 0) {
            $this->components->warn("{$unchecked} icon(s) were not checked.");
        } elseif ($changed === 0 && $dropped === 0) {
            $this->components->info('Every generated icon is level with the set it came from.');
        }
    }

    private function count(string $state, int $by = 1): void
    {
        $this->counts[$state] = ($this->counts[$state] ?? 0) + $by;
    }

    /**
     * One icon's name, with the set's own name for its drawing where that
     * differs, and the release it was read at.
     *
     * @param  Entry  $entry
     */
    private function label(string $icon, array $entry): string
    {
        $drawing = isset($entry['name']) ? " ({$entry['name']})" : '';

        return "  {$icon}{$drawing} <fg=gray>".($entry['version'] ?? '').'</>';
    }

    /**
     * An option's value, or null where it was not given.
     */
    private function text(string $option): ?string
    {
        $value = $this->option($option);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
