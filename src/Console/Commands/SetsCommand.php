<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Console\Commands;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Onelegdev\Glyph\Sets\IconSet;
use Onelegdev\Glyph\Sets\SetRepository;
use Onelegdev\Glyph\Sources\ArchiveSource;

/**
 * List the configured sets: where each is read from, the release it is pinned
 * to, what it draws, and whether it is cached for `--offline`.
 */
class SetsCommand extends Command
{
    protected $signature = 'glyph:sets';

    protected $description = 'List the configured icon sets, the version each is pinned to, and what is cached';

    public function handle(SetRepository $sets): int
    {
        try {
            $all = $sets->all();
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $default = config('glyph.set');
        $rows = [];

        foreach ($all as $name => $set) {
            $rows[] = [
                $name === $default ? "{$name} (default)" : $name,
                match (true) {
                    $set->npm !== null => "npm {$set->npm}",
                    $set->repo !== null => "github {$set->repo}",
                    default => '--from only',
                },
                $set->version ?? '',
                implode(', ', array_map(
                    fn (string $style): string => $style.' '.implode('/', $set->sizes($style)),
                    $set->styles(),
                )),
                $this->cached($sets, $set),
            ];
        }

        $this->table(['Set', 'Source', 'Version', 'Styles', 'Cached'], $rows);

        return self::SUCCESS;
    }

    /**
     * Whether the pinned release is cached: whole, which `--offline` can work
     * from, or partly, from icons fetched one at a time.
     */
    private function cached(SetRepository $sets, IconSet $set): string
    {
        if ($set->npm === null && $set->repo === null) {
            return '';
        }

        $source = $sets->source($set);

        return match ($source instanceof ArchiveSource ? $source->cacheStatus() : 'empty') {
            'complete' => 'yes',
            'partial' => 'partly',
            default => 'no',
        };
    }
}
