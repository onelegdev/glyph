<?php

declare(strict_types=1);

namespace Onelegdev\Icons;

use Onelegdev\Icons\Sets\IconSet;
use Onelegdev\Icons\Sets\SetRepository;

class Icons
{
    public function __construct(
        private readonly SetRepository $sets,
    ) {}

    /**
     * Every configured icon set, keyed by name.
     *
     * @return array<string, IconSet>
     */
    public function sets(): array
    {
        return $this->sets->all();
    }
}
