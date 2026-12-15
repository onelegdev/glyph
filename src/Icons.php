<?php

declare(strict_types=1);

namespace Onelegdev\Icons;

use Illuminate\Contracts\Config\Repository;
use Onelegdev\Icons\Mapping\IconMap;
use Onelegdev\Icons\Sets\IconSet;
use Onelegdev\Icons\Sets\SetRepository;

class Icons
{
    public function __construct(
        private readonly SetRepository $sets,
        private readonly Repository $config,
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

    /**
     * What each icon is called in each set: the package's map, with the
     * application's `icons.map` over it, reading names through each set's
     * manifest.
     */
    public function map(): IconMap
    {
        return IconMap::fromArray(
            require dirname(__DIR__).'/resources/maps/core.php',
            $this->config->get('icons.map'),
            $this->sets->manifests(),
        );
    }
}
