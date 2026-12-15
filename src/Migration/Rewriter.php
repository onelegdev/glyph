<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Migration;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

/**
 * Writes the target's names where a project wrote the old ones, by the byte
 * each name starts at.
 *
 * Only the name is replaced, so everything around it, quotes and spacing and
 * all, stays as it was. A file is rewritten from its end back, so an edit
 * never moves the offset of one still to come.
 */
final readonly class Rewriter
{
    public function __construct(
        private Filesystem $files,
    ) {}

    /**
     * Every file with its names rewritten, read and rewritten before any is
     * written, so a file that changed since it was scanned stops the
     * migration before it has touched anything.
     *
     * @param  array<string, list<Edit>>  $edits  By file.
     * @return array<string, string> Each file's new contents.
     */
    public function rewrite(array $edits): array
    {
        $rewritten = [];

        foreach ($edits as $file => $list) {
            $rewritten[$file] = self::apply($this->files->get($file), $list);
        }

        return $rewritten;
    }

    /**
     * One file's source with its names rewritten.
     *
     * @param  list<Edit>  $edits
     */
    public static function apply(string $source, array $edits): string
    {
        usort($edits, fn (Edit $a, Edit $b): int => $b->offset <=> $a->offset);

        $end = strlen($source);

        foreach ($edits as $edit) {
            $length = strlen($edit->from);

            if ($edit->offset < 0 || $edit->offset + $length > $end) {
                throw new RuntimeException("[{$edit->file}:{$edit->line}] has two names to rewrite in one place, or one past its end. Run the migration again.");
            }

            if (substr($source, $edit->offset, $length) !== $edit->from) {
                throw new RuntimeException("[{$edit->file}:{$edit->line}] no longer says [{$edit->from}] where it was found, so it changed since it was scanned. Run the migration again.");
            }

            $source = substr_replace($source, $edit->to, $edit->offset, $length);
            $end = $edit->offset;
        }

        return $source;
    }
}
