<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Console\Commands\Concerns;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Onelegdev\Icons\Lockfile;
use Onelegdev\Icons\Sets\IconSet;
use Onelegdev\Icons\Sources\GitHubSource;
use Onelegdev\Icons\Sources\IconSource;
use Onelegdev\Icons\Targets\Target;
use RuntimeException;

/**
 * The lockfile, read with a warning for every entry it could not trust, and
 * held against a release whose tag was moved since it was written.
 *
 * @mixin Command
 */
trait ReadsLockfile
{
    protected function readLockfile(Filesystem $files, Target $target): Lockfile
    {
        $lock = Lockfile::read($files, $target->lockPath());

        if ($lock->ignored() !== []) {
            $entries = implode(', ', array_map(fn (string $key): string => "[{$key}]", $lock->ignored()));

            $this->components->warn("[{$lock->path()}] has entries that were ignored, since they are not whole or not named like an icon: {$entries}. Check who changed the lockfile. They are dropped the next time it is written.");
        }

        return $lock;
    }

    /**
     * Refuse a release whose tag points at another commit than the lockfile
     * recorded for it.
     *
     * A commit the config pins is the application saying which one it
     * trusts, so the source is held to that instead, and the lockfile catches
     * up as icons are written.
     *
     * @throws RuntimeException
     */
    protected function guardRelease(Lockfile $lock, IconSet $set, IconSource $source): void
    {
        $version = $source->version();

        if ($version === null || $set->commit !== null && $source->commit() === $set->commit) {
            return;
        }

        $recorded = $lock->commits($set->name, $version);

        if ($recorded === []) {
            return;
        }

        $commit = $source->commit();

        if ($commit !== null && ! in_array($commit, $recorded, true)) {
            throw GitHubSource::moved($set->name, $version, $recorded[0], $commit, 'when the icons in the lockfile were written');
        }
    }
}
