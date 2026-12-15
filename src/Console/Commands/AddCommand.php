<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Onelegdev\Icons\Console\Commands\Concerns\ReadsLockfile;
use Onelegdev\Icons\IconName;
use Onelegdev\Icons\Lockfile;
use Onelegdev\Icons\Mapping\IconMap;
use Onelegdev\Icons\Sets\IconSet;
use Onelegdev\Icons\Sets\SetRepository;
use Onelegdev\Icons\Sources\IconSource;
use Onelegdev\Icons\Targets\Target;
use RuntimeException;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\search;
use function Laravel\Prompts\spin;

/**
 * Add icons from any configured set, the way `flux:icon` adds them from Lucide.
 *
 * A name is spelled `bell`, read from the application's set, or `lucide.bell`,
 * read from the set it names. Either way the icon is written as `bell`, so it
 * is `<flux:icon.bell />` whichever set drew it. Names are grouped by set, so a
 * run that names ten Lucide icons fetches Lucide once.
 */
class AddCommand extends Command
{
    use ReadsLockfile;

    protected $signature = 'icons:add
        {icons?* : The icons to add, as bell or lucide.bell}
        {--set= : The set to read names without a prefix from, instead of [icons.set]}
        {--from= : A directory of SVGs to read instead of fetching the set}
        {--ref= : The version or ref to read instead of the one the set pins}
        {--offline : Read only what is already cached, and fail rather than fetch}
        {--force : Overwrite icons that already exist}';

    protected $description = 'Add icons from any configured set as Flux icon components';

    private int $written = 0;

    /**
     * The map, read once a run for the classes a concept's icon needs.
     */
    private ?IconMap $map = null;

    public function handle(SetRepository $sets, Target $target, Filesystem $files): int
    {
        $this->written = 0;
        $this->map = null;

        try {
            $groups = $this->groups($sets);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($groups === [] && ! $this->input->isInteractive()) {
            $this->components->error('Name at least one icon, like `php artisan icons:add lucide.bell`.');

            return self::FAILURE;
        }

        $lock = $this->readLockfile($files, $target);

        $status = $groups === []
            ? $this->search($sets, $target, $files, $lock)
            : $this->addGroups($groups, $sets, $target, $files, $lock);

        if ($this->written > 0) {
            $lock->save();

            $this->clearCompiledViews();

            $this->newLine();
            $this->components->info("{$this->written} icon(s) written to {$target->directory()}.");
        }

        return $status;
    }

    /**
     * The names this run was given, grouped by the set each is read from.
     *
     * @return array<string, list<string>>
     */
    private function groups(SetRepository $sets): array
    {
        /** @var list<string> $icons */
        $icons = (array) $this->argument('icons');

        $fallback = null;
        $groups = [];

        foreach ($icons as $icon) {
            if (str_contains($icon, '.')) {
                [$set, $name] = explode('.', $icon, 2);

                if (! $sets->has($set)) {
                    throw new InvalidArgumentException("[{$icon}] names the set [{$set}], which is not configured in [icons.sets].");
                }
            } else {
                [$set, $name] = [$fallback ??= $this->fallback($sets), $icon];
            }

            if (! IconName::isValid($name)) {
                throw new InvalidArgumentException("[{$icon}] is not an icon name. Spell it like bell, or lucide.bell to name the set.");
            }

            $groups[$set][] = $name;
        }

        // Each name once, in the order typed.
        return array_map(fn (array $names): array => array_values(array_unique($names)), $groups);
    }

    /**
     * The set a name without a prefix is read from: `--set`, or the
     * application's own.
     */
    private function fallback(SetRepository $sets): string
    {
        $option = $this->option('set');

        if (! is_string($option) || $option === '') {
            return $sets->default();
        }

        if (! $sets->has($option)) {
            throw new InvalidArgumentException("--set names [{$option}], which is not configured in [icons.sets].");
        }

        return $option;
    }

    /**
     * Add every named icon, one set at a time.
     *
     * A set that cannot be read fails its own names and not the others: a
     * Lucide outage says nothing about the Heroicons on the same line.
     *
     * @param  array<string, list<string>>  $groups
     */
    private function addGroups(array $groups, SetRepository $sets, Target $target, Filesystem $files, Lockfile $lock): int
    {
        $status = self::SUCCESS;

        foreach ($groups as $name => $names) {
            try {
                $set = $sets->get($name);
                $source = $sets->source($set, $this->text('from'), $this->text('ref'), (bool) $this->option('offline'));

                $this->guardRelease($lock, $set, $source);

                foreach ($names as $icon) {
                    if (! $this->add($set, $source, $icon, $target, $files, $lock)) {
                        $status = self::FAILURE;
                    }
                }
            } catch (InvalidArgumentException|RuntimeException $e) {
                $this->components->error($e->getMessage());

                $status = self::FAILURE;
            }
        }

        return $status;
    }

    /**
     * Search one set and add icons from it until the user is done.
     */
    private function search(SetRepository $sets, Target $target, Filesystem $files, Lockfile $lock): int
    {
        try {
            $set = $sets->get($this->fallback($sets));

            // Listing a set needs all of it, which for a repository is one
            // archive rather than a file at a time.
            $source = $sets->source($set, $this->text('from'), $this->text('ref'), (bool) $this->option('offline'), whole: true);

            // The names come from file names in the source, not from the user,
            // so they pass the same check as a name typed on the command line.
            $names = array_values(array_filter(
                spin(fn (): array => $set->names($source), "Reading the [{$set->name}] icons..."),
                IconName::isValid(...),
            ));

            $this->guardRelease($lock, $set, $source);
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($names === []) {
            $this->components->error("Icon set [{$set->name}] has no icons to choose from.");

            return self::FAILURE;
        }

        $status = self::SUCCESS;

        do {
            $icon = (string) search(
                label: "Which {$set->name} icon?",
                options: fn (string $query): array => $this->matching($names, $query),
                placeholder: 'e.g. bell',
                scroll: 10,
            );

            if (! $this->add($set, $source, $icon, $target, $files, $lock)) {
                $status = self::FAILURE;
            }
        } while (confirm('Add another icon?', default: false));

        return $status;
    }

    /**
     * The names that match a search, those that start with it first.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private function matching(array $names, string $query): array
    {
        $query = strtolower(trim($query));

        if ($query === '') {
            return $names;
        }

        $starts = [];
        $contains = [];

        foreach ($names as $name) {
            if (str_starts_with($name, $query)) {
                $starts[] = $name;
            } elseif (str_contains($name, $query)) {
                $contains[] = $name;
            }
        }

        return [...$starts, ...$contains];
    }

    /**
     * Write one icon and record it, and say whether the name was answered.
     *
     * An icon that already exists is kept, which is an answer: it may be one
     * somebody drew, and `--force` is how to say otherwise.
     */
    private function add(IconSet $set, IconSource $source, string $name, Target $target, Filesystem $files, Lockfile $lock): bool
    {
        $cells = $target->cells($set, $source, $name);

        if ($cells === []) {
            $this->components->twoColumnDetail($name, "<fg=red>not in [{$set->name}]</>");

            return false;
        }

        $path = $target->path($name);

        if ($files->exists($path) && ! $this->option('force')) {
            $this->components->twoColumnDetail($name, '<fg=yellow>exists, kept</>');

            return true;
        }

        try {
            // What the icon needs whichever set draws it, like a spinner's
            // `animate-spin`.
            $this->map ??= $this->laravel->make(IconMap::class);

            $class = $this->map->concept($set->name, $name)?->class;

            $component = $target->render($set, $source, $cells, $class);
        } catch (InvalidArgumentException $e) {
            $this->components->twoColumnDetail($name, '<fg=red>refused</>');
            $this->components->error($e->getMessage());

            return false;
        }

        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, $component);

        $version = $source->version();

        $lock->put($name, $set->name, $version, Lockfile::digest($source, $cells), commit: $source->commit());

        $this->written++;

        $this->components->twoColumnDetail($name, '<fg=green>'.trim($set->name.' '.$version).'</>');

        return true;
    }

    /**
     * Throw away compiled views, so the icons just written are what renders.
     *
     * Blade caches a compiled view by the source it was compiled from, and a
     * compiled view can hold the path of a component that was replaced. Clearing
     * costs one recompile, which is what editing any view by hand costs.
     */
    private function clearCompiledViews(): void
    {
        if ($this->callSilently('view:clear') !== self::SUCCESS) {
            $this->components->warn('The compiled views could not be cleared. Run `php artisan view:clear`, or the icons just written may not be what renders.');
        }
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
