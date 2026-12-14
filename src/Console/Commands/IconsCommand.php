<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Console\Commands;

use Illuminate\Console\Command;

class IconsCommand extends Command
{
    /**
     * The command signature.
     */
    protected $signature = 'icons:placeholder';

    /**
     * The command description.
     */
    protected $description = 'Placeholder Artisan command shipped by the package icons.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->line('Icons placeholder command executed.');

        return self::SUCCESS;
    }
}
