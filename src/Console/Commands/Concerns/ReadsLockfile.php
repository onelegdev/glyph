<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Console\Commands\Concerns;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Onelegdev\Icons\Lockfile;
use Onelegdev\Icons\Targets\Target;

/**
 * The lockfile, read with a warning for every entry it could not trust.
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
}
