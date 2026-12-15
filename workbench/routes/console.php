<?php

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Onelegdev\Icons\Sets\Manifest;
use Onelegdev\Icons\Sets\SetRepository;

/*
 * `composer manifests`: write `resources/manifests/{set}.json` for the release
 * each set in `config/icons.php` pins. Run it after changing a pin, and commit
 * what it writes: the mapping tests read the names a pinned release has from
 * these files, so a pin bumped without them fails there rather than in an app.
 */
Artisan::command('icons:manifests {sets?* : The sets to write, every shipped set if none}', function (SetRepository $repository, Filesystem $files): int {
    /** @var list<string> $names */
    $names = (array) $this->argument('sets') ?: array_keys($repository->all());

    foreach ($names as $name) {
        $set = $repository->get($name);
        $manifest = Manifest::from($set, $repository->source($set, whole: true));

        if ($manifest->version !== $set->version) {
            $this->components->error("[{$name}] is pinned to [{$set->version}] but read as [{$manifest->version}].");

            return Command::FAILURE;
        }

        $files->ensureDirectoryExists(dirname($repository->manifestPath($name)));
        $files->put($repository->manifestPath($name), $manifest->toJson());

        $this->components->twoColumnDetail(
            "{$name} {$manifest->version}",
            count($manifest->names()).' names, '.count($manifest->aliases()).' aliases',
        );
    }

    return Command::SUCCESS;
})->purpose('Write the manifest of each shipped icon set from the release it pins');
