<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Console\Commands;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Onelegdev\Icons\Mapping\IconMap;
use Onelegdev\Icons\Scanning\Classifier;
use Onelegdev\Icons\Scanning\FluxInternals;
use Onelegdev\Icons\Scanning\Pattern;
use Onelegdev\Icons\Scanning\Reference;
use Onelegdev\Icons\Scanning\Scanner;
use Onelegdev\Icons\Targets\Target;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Report every icon a project names: the set it is drawn from, where it is
 * used, whether the map can carry it to another set, and what draws it.
 *
 * Beside the project's own uses, it reports what Flux draws by name inside its
 * own components, and what it draws inline where no icon file reaches.
 *
 * @phpstan-type IconRow array{name: string, set: string, concept: string|null, drawn_by: string, uses: int, dynamic: int, files: int, references: list<array{file: string, line: int, pattern: string}>}
 * @phpstan-type DynamicRow array{file: string, line: int, pattern: string, expression: string, names: list<string>}
 * @phpstan-type FluxRow array{name: string, concept: string, used_by: list<string>, set: string, drawn_by: string}
 * @phpstan-type InlineRow array{package: string, component: string, draws: string}
 * @phpstan-type Report array{set: string|null, icons: list<IconRow>, dynamic: list<DynamicRow>, flux: list<FluxRow>, inline: list<InlineRow>}
 */
class ScanCommand extends Command
{
    protected $signature = 'icons:scan
        {--path=* : A file or directory to scan instead of [icons.paths]}
        {--json : Print the report as JSON, for CI}';

    protected $description = 'Report every icon the project uses, the set each is drawn from, and whether the map can migrate it';

    public function handle(Scanner $scanner, Target $target, FluxInternals $flux): int
    {
        try {
            $classifier = $this->laravel->make(Classifier::class);
            $map = $this->laravel->make(IconMap::class);

            $references = $classifier->classifyAll($scanner->scan($this->paths(), $target->directory()));

            $report = $this->report($references, $classifier, $map, $flux);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->output->writeln(
                json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                OutputInterface::OUTPUT_RAW,
            );

            return self::SUCCESS;
        }

        $this->render($report);

        return self::SUCCESS;
    }

    /**
     * The paths to scan: those given, from the project's root, or
     * `icons.paths`.
     *
     * @return list<string>
     */
    private function paths(): array
    {
        /** @var list<string> $given */
        $given = (array) $this->option('path');

        if ($given === []) {
            $configured = config('icons.paths');

            return array_values(array_filter(is_array($configured) ? $configured : [], is_string(...)));
        }

        $paths = [];

        foreach ($given as $path) {
            $absolute = preg_match('~^(?:/|\\\\|[A-Za-z]:[/\\\\])~', $path) === 1 ? $path : $this->laravel->basePath($path);

            if (! file_exists($absolute)) {
                throw new InvalidArgumentException("[{$path}] is not a file or directory to scan.");
            }

            $paths[] = $absolute;
        }

        return $paths;
    }

    /**
     * @param  list<Reference>  $references
     * @return Report
     */
    private function report(array $references, Classifier $classifier, IconMap $map, FluxInternals $flux): array
    {
        /** @var array<string, IconRow> $icons */
        $icons = [];

        /** @var array<string, DynamicRow> $dynamic */
        $dynamic = [];

        /** @var array<string, array<string, true>> $files */
        $files = [];

        foreach ($references as $reference) {
            $file = $this->relative($reference->file);

            if ($reference->dynamic()) {
                $key = $file."\0".$reference->line."\0".$reference->expression;

                $dynamic[$key] ??= [
                    'file' => $file,
                    'line' => $reference->line,
                    'pattern' => $reference->pattern->value,
                    'expression' => (string) $reference->expression,
                    'names' => [],
                ];

                if ($reference->name !== null) {
                    $dynamic[$key]['names'][] = $reference->name;
                }
            }

            $name = $reference->name;

            // A closing tag is part of its opening one.
            if ($name === null || $reference->pattern === Pattern::ClosingTag) {
                continue;
            }

            $set = $reference->set ?? $classifier->classify($name);

            $icons[$name] ??= [
                'name' => $name,
                'set' => $set,
                'concept' => $map->concept($set, $name)?->key,
                'drawn_by' => $classifier->drawnBy($name),
                'uses' => 0,
                'dynamic' => 0,
                'files' => 0,
                'references' => [],
            ];

            if (! $reference->pattern->isUse()) {
                continue;
            }

            $icons[$name]['uses']++;
            $icons[$name]['dynamic'] += $reference->dynamic() ? 1 : 0;
            $icons[$name]['references'][] = ['file' => $file, 'line' => $reference->line, 'pattern' => $reference->pattern->value];

            $files[$name][$file] = true;
            $icons[$name]['files'] = count($files[$name]);
        }

        ksort($icons, SORT_STRING);

        $set = config('icons.set');

        return [
            'set' => is_string($set) ? $set : null,
            'icons' => array_values($icons),
            'dynamic' => array_values($dynamic),
            'flux' => $this->flux($classifier, $map, $flux),
            'inline' => $this->inline($flux),
        ];
    }

    /**
     * What the application's Flux packages draw by name inside their own
     * components, by the Heroicons name they ask for.
     *
     * @return list<FluxRow>
     */
    private function flux(Classifier $classifier, IconMap $map, FluxInternals $flux): array
    {
        $rows = [];

        foreach ($map->concepts() as $key => $concept) {
            $usedBy = array_values(array_intersect($concept->usedBy, $flux->packages()));
            $name = $concept->name(Classifier::FLUX_SET);

            if ($usedBy === [] || $name === null) {
                continue;
            }

            $rows[$name] = [
                'name' => $name,
                'concept' => $key,
                'used_by' => $usedBy,
                'set' => $classifier->classify($name),
                'drawn_by' => $classifier->drawnBy($name),
            ];
        }

        ksort($rows, SORT_STRING);

        return array_values($rows);
    }

    /**
     * @return list<InlineRow>
     */
    private function inline(FluxInternals $flux): array
    {
        $rows = [];

        foreach ($flux->inline() as $package => $components) {
            foreach ($components as $component => $draws) {
                $rows[] = ['package' => $package, 'component' => $component, 'draws' => $draws];
            }
        }

        return $rows;
    }

    /**
     * @param  Report  $report
     */
    private function render(array $report): void
    {
        if ($report['icons'] === []) {
            $this->components->info('No icons found.');
        } else {
            $this->section('Icons'.($report['set'] === null ? '' : " ([icons.set] is {$report['set']})"));

            $this->table(['Icon', 'Set', 'Uses', 'Files', 'Concept', 'Drawn by'], array_map(fn (array $icon): array => [
                $icon['name'],
                $icon['set'],
                $icon['dynamic'] > 0 ? "{$icon['uses']} ({$icon['dynamic']} dynamic)" : (string) $icon['uses'],
                (string) $icon['files'],
                $icon['concept'] ?? '-',
                $icon['drawn_by'] === 'missing' ? '<fg=red>missing</>' : $icon['drawn_by'],
            ], $report['icons']));
        }

        if ($report['dynamic'] !== []) {
            $this->section('Dynamic references, which icons:migrate reports but does not rewrite');

            foreach ($report['dynamic'] as $row) {
                $this->components->twoColumnDetail(
                    OutputFormatter::escape("{$row['file']}:{$row['line']}"),
                    OutputFormatter::escape($row['expression']),
                );
            }
        }

        if ($report['flux'] !== []) {
            $this->section('Drawn by name inside Flux');

            $this->table(['Icon', 'Concept', 'Used by', 'Set', 'Drawn by'], array_map(fn (array $row): array => [
                $row['name'],
                $row['concept'],
                implode(', ', $row['used_by']),
                $row['set'],
                $row['drawn_by'],
            ], $report['flux']));
        }

        if ($report['inline'] !== []) {
            $this->section('Drawn inline by Flux, which no icon file reaches');

            foreach ($report['inline'] as $row) {
                $this->components->twoColumnDetail("{$row['package']} {$row['component']}", $row['draws']);
            }
        }

        $missing = array_column(array_filter(
            $report['icons'],
            fn (array $icon): bool => $icon['drawn_by'] === 'missing' && $icon['uses'] > 0,
        ), 'name');

        if ($missing !== []) {
            $this->newLine();
            $this->components->warn(count($missing).' icon(s) have no file and are not drawn by Flux, so they render nothing: '.implode(', ', $missing).'.');
        }
    }

    private function section(string $title): void
    {
        $this->newLine();
        $this->line("  <options=bold>{$title}</>");
        $this->newLine();
    }

    /**
     * A path from the project's root where it is inside it, with forward
     * slashes, so a report reads the same on every machine.
     */
    private function relative(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $base = rtrim(str_replace('\\', '/', $this->laravel->basePath()), '/').'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }
}
