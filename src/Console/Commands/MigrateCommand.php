<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Onelegdev\Glyph\Console\Commands\Concerns\ReadsLockfile;
use Onelegdev\Glyph\Console\Commands\Concerns\ReadsOptions;
use Onelegdev\Glyph\Console\Commands\Concerns\ScansProject;
use Onelegdev\Glyph\Lockfile;
use Onelegdev\Glyph\Mapping\IconMap;
use Onelegdev\Glyph\Migration\Change;
use Onelegdev\Glyph\Migration\Changeset;
use Onelegdev\Glyph\Migration\Edit;
use Onelegdev\Glyph\Migration\IconFile;
use Onelegdev\Glyph\Migration\MigrationPlan;
use Onelegdev\Glyph\Migration\Rewriter;
use Onelegdev\Glyph\Migration\Status;
use Onelegdev\Glyph\Scanning\Classifier;
use Onelegdev\Glyph\Scanning\FluxInternals;
use Onelegdev\Glyph\Scanning\Reference;
use Onelegdev\Glyph\Scanning\Scanner;
use Onelegdev\Glyph\Sets\SetRepository;
use Onelegdev\Glyph\Targets\Target;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Process\Process;

use function Laravel\Prompts\confirm;

/**
 * Move every icon in a project to another set, including the ones Flux draws
 * inside its own components.
 *
 * The project's own names are rewritten to the target set's, and its icons
 * generated. The names Flux asks for are generated from the target set under
 * the names Flux asks for, since Flux reads the application's icons ahead of
 * its own. The plan is shown first, and nothing changes until it is accepted
 * (or `--yes` given) in a project whose files are committed, so `git diff` shows the migration
 * and `git checkout` undoes it.
 */
class MigrateCommand extends Command
{
    use ReadsLockfile;
    use ReadsOptions;
    use ScansProject;

    protected $signature = 'glyph:migrate
        {--to= : The set to migrate to}
        {--from= : Migrate only the icons drawn from this set}
        {--path=* : A file or directory to migrate instead of [glyph.paths]}
        {--source= : A directory of the target set\'s SVGs to read instead of fetching it}
        {--ref= : The version or ref of the target set to read instead of the one it pins}
        {--offline : Read only what is already cached, and fail rather than fetch}
        {--dry-run : Show what would change, and change nothing}
        {--shadow-only : Rewrite no names, and draw the target set\'s icons under the names the project uses}
        {--accept-guesses : Migrate names the map does not know to the target set\'s icon by the same name}
        {--allow-dirty : Migrate even where the files it changes are not committed to git}
        {--y|yes : Migrate without asking, as a run without a prompt must}';

    protected $description = 'Move every icon in the project, and those Flux draws itself, to another set';

    public function handle(Scanner $scanner, Target $target, FluxInternals $flux, SetRepository $sets, Filesystem $files, Rewriter $rewriter): int
    {
        try {
            [$to, $from] = $this->sets($sets);

            $classifier = $this->laravel->make(Classifier::class);

            $plan = MigrationPlan::make(
                $classifier->classifyAll($scanner->scan($this->paths(), $target->directory())),
                $to,
                $this->laravel->make(IconMap::class),
                $classifier,
                $flux,
                $sets->manifest($to),
                $from,
                (bool) $this->option('shadow-only'),
                (bool) $this->option('accept-guesses'),
            );
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($plan->conflicts !== []) {
            foreach ($plan->conflicts as $conflict) {
                $this->components->error($conflict);
            }

            return self::FAILURE;
        }

        $this->render($plan, $flux, $target);

        if ($plan->isEmpty()) {
            $this->newLine();
            $this->components->info("Nothing to migrate: every icon the map or a name can carry to [{$to}] is drawn from it already.");

            return self::SUCCESS;
        }

        $this->newLine();
        $this->line('  '.$this->summary($plan));

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->components->info('Dry run: nothing was changed.');

            return self::SUCCESS;
        }

        if (! $this->option('allow-dirty') && ! $this->committed($plan, $target)) {
            return self::FAILURE;
        }

        // Without a prompt there is nobody to accept the plan, so it is only
        // accepted when the command says so.
        if (! $this->option('yes') && ! $this->input->isInteractive()) {
            $this->components->error('Nothing was changed: pass --yes to migrate without a prompt.');

            return self::FAILURE;
        }

        if (! $this->option('yes') && ! confirm("Migrate the project to [{$to}]?", default: false)) {
            $this->components->info('Nothing was changed.');

            return self::SUCCESS;
        }

        // Everything is worked out before anything is written: a drawing the
        // set lacks, or a file that changed since it was scanned, stops the
        // migration with the project as it was.
        try {
            [$icons, $version, $commit] = $this->generate($plan, $sets, $target, $files);
            $rewritten = $rewriter->rewrite($plan->edits);
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->components->error($e->getMessage());
            $this->components->info('Nothing was changed.');

            return self::FAILURE;
        }

        return $this->apply($plan, $icons, $version, $commit, $rewritten, $target, $files);
    }

    /**
     * The set to migrate to, and the one set to migrate from, if any.
     *
     * @return array{0: string, 1: string|null}
     */
    private function sets(SetRepository $sets): array
    {
        $to = $this->text('to');
        $from = $this->text('from');

        if ($to === null) {
            throw new InvalidArgumentException('Name the set to migrate to, like `php artisan glyph:migrate --to=lucide`.');
        }

        foreach (['--to' => $to, '--from' => $from] as $option => $set) {
            if ($set !== null && ! $sets->has($set)) {
                throw new InvalidArgumentException("{$option} names [{$set}], which is not configured in [glyph.sets].");
            }
        }

        if ($from === $to) {
            throw new InvalidArgumentException("--from and --to both name [{$to}], so there is nothing to migrate.");
        }

        return [$to, $from];
    }

    /**
     * Every icon the migration writes, and the release and commit it was read at.
     *
     * @return array{0: array<string, array{contents: string, digest: string}>, 1: string|null, 2: string|null}
     */
    private function generate(MigrationPlan $plan, SetRepository $sets, Target $target, Filesystem $files): array
    {
        $generated = $plan->generated();

        if ($generated === []) {
            return [[], null, null];
        }

        $set = $sets->get($plan->to);

        // A migration reads dozens of drawings, which is one archive rather
        // than a request each.
        $source = $sets->source($set, $this->text('source'), $this->text('ref'), (bool) $this->option('offline'), whole: true);

        $icons = [];
        $missing = [];

        foreach ($generated as $file) {
            $cells = $target->cells($set, $source, $file->drawing);

            if ($cells === []) {
                $missing[] = $file->drawing;

                continue;
            }

            $icons[$file->name] = [
                'contents' => $target->render($set, $source, $cells, $file->class),
                'digest' => Lockfile::digest($source, $cells),
            ];
        }

        if ($missing !== []) {
            $missing = array_values(array_unique($missing));

            throw new RuntimeException("[{$set->name}] has no drawing for [".implode('], [', $missing).'], which the migration needs. Check the names in [glyph.map] against the release the set pins.');
        }

        // Read again in `apply()`, which warns about what it ignores.
        $this->guardRelease(Lockfile::read($files, $target->lockPath()), $set, $source);

        return [$icons, $source->version(), $source->commit()];
    }

    /**
     * Write the icons, rewrite the names, remove what nothing uses, and make
     * the target set the application's, all of it or none of it.
     *
     * @param  array<string, array{contents: string, digest: string}>  $icons
     * @param  array<string, string>  $rewritten
     */
    private function apply(MigrationPlan $plan, array $icons, ?string $version, ?string $commit, array $rewritten, Target $target, Filesystem $files): int
    {
        $lock = $this->readLockfile($files, $target);
        $changes = new Changeset($files);

        foreach ($plan->generated() as $file) {
            $changes->put($target->path($file->name), $icons[$file->name]['contents']);

            $lock->put($file->name, $plan->to, $version, $icons[$file->name]['digest'], $file->drawing, $commit);
        }

        foreach ($rewritten as $path => $contents) {
            $changes->put($path, $contents);
        }

        foreach ($plan->removed() as $name) {
            $changes->delete($target->path($name));

            $lock->forget($name);
        }

        if ($plan->generated() !== [] || $plan->removed() !== []) {
            $contents = $lock->contents();

            $contents === null ? $changes->delete($lock->path()) : $changes->put($lock->path(), $contents);
        }

        $config = $this->adopt($plan->to, $files);

        if ($config !== null) {
            $changes->put($this->laravel->configPath('glyph.php'), $config);
        }

        try {
            $changes->commit();
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        config(['glyph.set' => $plan->to]);

        if ($this->callSilently('view:clear') !== self::SUCCESS) {
            $this->components->warn('The compiled views could not be cleared. Run `php artisan view:clear`, or what renders may still be the old icons.');
        }

        $this->newLine();
        $this->components->info("Migrated to [{$plan->to}]. Review it with `git diff`.");

        if ($config !== null && $this->laravel->configurationIsCached()) {
            $this->components->warn('The configuration is cached, so the application keeps [glyph.set] as it was until `php artisan config:cache` runs again.');
        }

        $this->warnings($plan);

        return self::SUCCESS;
    }

    /**
     * Whether every file the migration changes is committed to git, and if
     * not, why not.
     */
    private function committed(MigrationPlan $plan, Target $target): bool
    {
        $config = $this->laravel->configPath('glyph.php');
        $config = is_file($config) ? [$config] : [];

        // Every file the migration writes over, writes or deletes.
        $touched = [
            ...array_keys($plan->edits),
            ...array_map(fn (IconFile $file): string => $target->path($file->name), $plan->generated()),
            ...array_map($target->path(...), $plan->removed()),
            ...($plan->generated() !== [] || $plan->removed() !== [] ? [$target->lockPath()] : []),
            ...$config,
        ];

        // The whole icon directory, so a `git clean` of it after the
        // migration takes nothing of somebody's own with it.
        $status = $this->status([...array_keys($plan->edits), $target->directory(), ...$config]);

        // Ignored files count as not committed too where the migration
        // changes one: git has nothing to put them back from either. Only
        // those, since a `.DS_Store` beside the icons is ignored as well, and
        // the migration leaves it be.
        $ignored = $status === null ? null : $this->status($touched, ignored: true);

        if ($status === null || $ignored === null) {
            $this->components->error('The files the migration changes are not in a git repository, or git could not be run, so there would be nothing to undo the migration with. Commit the project to git first, or pass --allow-dirty.');

            return false;
        }

        $changed = [...$status, ...array_filter($ignored, fn (string $line): bool => str_starts_with($line, '!! '))];

        if ($changed === []) {
            return true;
        }

        $this->components->error('Files the migration changes have changes that are not committed. Commit or stash them first, so `git diff` shows the migration alone and `git checkout` undoes it, or pass --allow-dirty.');
        $this->components->bulletList(array_map(fn (string $line): string => OutputFormatter::escape(substr($line, 3)), $changed));

        return false;
    }

    /**
     * What `git status` says about some paths, a line each, or null where git
     * could not say.
     *
     * Paths go from the project's root, which is where git runs, so a path
     * reached through a link reads as the same path. A path inside a directory
     * git ignores is reported as that directory.
     *
     * @param  list<string>  $paths
     * @return list<string>|null
     */
    private function status(array $paths, bool $ignored = false): ?array
    {
        $process = new Process([
            'git', 'status', '--porcelain', '--untracked-files=all',
            ...($ignored ? ['--ignored=matching'] : []),
            '--', ...array_map($this->relative(...), $paths),
        ], $this->laravel->basePath());

        $process->run();

        if (! $process->isSuccessful()) {
            return null;
        }

        return array_values(array_filter(
            explode("\n", str_replace("\r", '', $process->getOutput())),
            fn (string $line): bool => trim($line) !== '',
        ));
    }

    /**
     * The published config with the target set made the application's, or
     * null where it is not to be written.
     */
    private function adopt(string $to, Filesystem $files): ?string
    {
        $path = $this->laravel->configPath('glyph.php');

        if (! $files->isFile($path)) {
            if (config('glyph.set') !== $to) {
                $this->components->warn("[glyph.set] is still the package's default. Publish the config with `php artisan vendor:publish --tag=glyph-config` and set it to [{$to}].");
            }

            return null;
        }

        $contents = $files->get($path);

        // Only a name that is safe to write between quotes in PHP.
        if (! SetRepository::isName($to)) {
            $this->components->warn("Set [glyph.set] to [{$to}] in config/glyph.php.");

            return null;
        }

        $updated = preg_replace('/([\'"]set[\'"]\s*=>\s*)([\'"])[a-z0-9_-]*\2/', '${1}\''.$to.'\'', $contents, 1, $count);

        if (! is_string($updated) || $count !== 1) {
            $this->components->warn("Set [glyph.set] to [{$to}] in config/glyph.php. It is not a plain string there, so it was left as it is.");

            return null;
        }

        return $updated !== $contents ? $updated : null;
    }

    private function summary(MigrationPlan $plan): string
    {
        $parts = [
            'Rewrites '.$plan->rewrites().' name(s) in '.count($plan->edits).' file(s)',
            'writes '.count($plan->generated()).' icon file(s)',
            'removes '.count($plan->removed()),
        ];

        return implode(', ', $parts).'.';
    }

    /**
     * What the migration left for a person, said again after it ran.
     */
    private function warnings(MigrationPlan $plan): void
    {
        $guesses = $this->names($plan->changes, fn (Change $change): bool => $change->status === Status::Guess && ! $change->migrates);
        $missing = $this->names($plan->changes, fn (Change $change): bool => $change->status === Status::Missing);
        $fallen = $this->names($plan->changes, fn (Change $change): bool => $change->status === Status::Flux && $change->renames());
        $dynamic = $this->names($plan->changes, fn (Change $change): bool => $change->renames() && $change->dynamic() > 0);

        if ($guesses !== '') {
            $this->components->warn("Left as they are, since the map does not know them: {$guesses}. --accept-guesses migrates each to [{$plan->to}]'s icon by the same name.");
        }

        if ($missing !== '') {
            $this->components->warn("[{$plan->to}] has nothing for {$missing}, so they are drawn as before.");
        }

        if ($fallen !== '') {
            $this->components->warn("[{$plan->to}] has nothing for {$fallen}, so they were rewritten to the Heroicons Flux draws itself.");
        }

        if ($dynamic !== '') {
            $this->components->warn("Expressions and arrays still name {$dynamic} by the old name, since only a person can tell what reaches Flux. Change them by hand, as listed above.");
        }

        if ($plan->unused !== []) {
            $this->components->warn('Nothing uses '.implode(', ', $plan->unused).' any more. They were not written by this package, so they were kept.');
        }
    }

    /**
     * @param  array<string, Change>  $changes
     * @param  callable(Change): bool  $filter
     */
    private function names(array $changes, callable $filter): string
    {
        return implode(', ', array_keys(array_filter($changes, $filter)));
    }

    private function render(MigrationPlan $plan, FluxInternals $flux, Target $target): void
    {
        $to = $plan->to;
        $heading = ucfirst($to);

        $migrating = array_filter($plan->changes, fn (Change $change): bool => $change->migrates);

        if ($migrating !== []) {
            $this->section("Moving to [{$to}]".($plan->shadowOnly ? ', drawn under the names the project uses' : ''));

            $this->table(['Icon', 'Set', $heading, 'Uses'], array_map(fn (Change $change): array => [
                $change->name,
                $change->set,
                $change->target.match ($change->status) {
                    Status::Guess => ' (guess)',
                    Status::Flux => " (Flux's own)",
                    default => '',
                },
                $this->uses($change),
            ], array_values($migrating)));
        }

        $guesses = array_filter($plan->changes, fn (Change $change): bool => $change->status === Status::Guess && ! $change->migrates);

        if ($guesses !== []) {
            $this->section('Guesses, which --accept-guesses migrates');

            $this->table(['Icon', 'Set', 'Guess', 'Uses'], array_map(fn (Change $change): array => [
                $change->name,
                $change->set,
                (string) $change->target,
                $this->uses($change),
            ], array_values($guesses)));
        }

        $missing = array_filter($plan->changes, fn (Change $change): bool => $change->status === Status::Missing);

        if ($missing !== []) {
            $this->section("Not in [{$to}], so drawn as before");

            $this->table(['Icon', 'Set', 'Concept', 'Uses'], array_map(fn (Change $change): array => [
                $change->name,
                $change->set,
                $change->concept->key ?? '-',
                $this->uses($change),
            ], array_values($missing)));
        }

        $left = array_filter($plan->changes, fn (Change $change): bool => in_array($change->status, [Status::Unchanged, Status::Custom, Status::Skipped], true));

        if ($left !== []) {
            $this->section('Left as they are');

            foreach ($left as $change) {
                $this->components->twoColumnDetail($change->name, match ($change->status) {
                    Status::Unchanged => "already {$change->set}",
                    Status::Custom => $change->set === Classifier::CUSTOM ? 'custom' : 'its own file, which credits no set',
                    default => "{$change->set}, not {$plan->from}",
                });
            }
        }

        $this->renderDynamic($plan);
        $this->renderFlux($plan, $flux);
        $this->renderFiles($plan, $target);
        $this->renderEdits($plan);
    }

    private function renderDynamic(MigrationPlan $plan): void
    {
        if ($plan->dynamic === []) {
            return;
        }

        $this->section('Dynamic references, which are not rewritten: change them by hand');

        /** @var array<string, array{reference: Reference, names: list<string>}> $grouped */
        $grouped = [];

        foreach ($plan->dynamic as $reference) {
            $key = $reference->file."\0".$reference->line."\0".$reference->expression;

            $grouped[$key] ??= ['reference' => $reference, 'names' => []];

            if ($reference->name !== null) {
                $grouped[$key]['names'][] = $reference->name;
            }
        }

        foreach ($grouped as ['reference' => $reference, 'names' => $names]) {
            $this->components->twoColumnDetail(
                OutputFormatter::escape($this->relative($reference->file).':'.$reference->line),
                OutputFormatter::escape((string) $reference->expression),
            );

            $suggestions = array_map(function (string $name) use ($plan): string {
                $change = $plan->changes[$name];

                return match (true) {
                    $change->renames() => "{$name} → {$change->target}",
                    $change->migrates, $change->status === Status::Unchanged => "{$name} stays",
                    $change->status === Status::Guess => "{$name} → {$change->target} (guess)",
                    default => "{$name}: nothing in [{$plan->to}]",
                };
            }, array_values(array_unique($names)));

            if ($suggestions !== []) {
                $this->line('  <fg=gray>⤷ '.OutputFormatter::escape(implode(', ', $suggestions)).'</>');
            }
        }
    }

    private function renderFlux(MigrationPlan $plan, FluxInternals $flux): void
    {
        if ($plan->flux !== []) {
            $this->section('Drawn by name inside Flux, under the names Flux asks for');

            $this->table(['Icon', 'Used by', 'Set', ucfirst($plan->to)], array_map(fn (Change $change): array => [
                $change->name,
                implode(', ', array_intersect($change->concept->usedBy ?? [], $flux->packages())),
                $change->set,
                match ($change->status) {
                    Status::Mapped => (string) $change->target,
                    Status::Skipped => "- (stays {$change->set})",
                    Status::Flux => '- (none, Flux draws its own)',
                    default => "- (none, stays {$change->set})",
                },
            ], array_values($plan->flux)));
        }

        $inline = [];

        foreach ($flux->inline() as $package => $components) {
            foreach ($components as $component => $draws) {
                $inline["{$package} {$component}"] = $draws;
            }
        }

        if ($inline !== []) {
            $this->section('Drawn inline by Flux, which no icon file reaches');

            foreach ($inline as $component => $draws) {
                $this->components->twoColumnDetail($component, $draws);
            }
        }
    }

    private function renderFiles(MigrationPlan $plan, Target $target): void
    {
        $rows = [];

        foreach ($plan->files as $file) {
            $draws = "{$plan->to} {$file->drawing}".($file->flux ? ', for Flux' : '');

            $row = match ($file->action) {
                IconFile::WRITE => ['write', $draws],
                IconFile::REPLACE => ["replace {$file->replaces}", $draws],
                IconFile::REMOVE => ["remove {$file->replaces}", 'Flux draws it'],
                IconFile::KEEP => ['keep', "somebody's own drawing"],
                default => null,
            };

            if ($row !== null) {
                $rows[$file->name] = [$file->name, ...$row];
            }
        }

        foreach ($plan->removals as $name) {
            $rows[$name] = [$name, 'remove', 'nothing uses it'];
        }

        foreach ($plan->unused as $name) {
            $rows[$name] = [$name, 'keep', 'nothing uses it, but this package did not write it'];
        }

        if ($rows === []) {
            return;
        }

        ksort($rows, SORT_STRING);

        $this->section('Icon files in '.$this->relative($target->directory()));

        $this->table(['Icon', 'Change', 'Draws'], array_values($rows));
    }

    private function renderEdits(MigrationPlan $plan): void
    {
        if ($plan->edits === []) {
            return;
        }

        $this->section('Names rewritten, by file');

        $this->table(['File', 'Names', 'Rewrites'], array_map(fn (string $file, array $edits): array => [
            $this->relative($file),
            (string) count($edits),
            implode(', ', array_unique(array_map(fn (Edit $edit): string => "{$edit->from} → {$edit->to}", $edits))),
        ], array_keys($plan->edits), array_values($plan->edits)));
    }

    private function uses(Change $change): string
    {
        $dynamic = $change->dynamic();

        return $dynamic > 0 ? "{$change->uses()} ({$dynamic} dynamic)" : (string) $change->uses();
    }
}
