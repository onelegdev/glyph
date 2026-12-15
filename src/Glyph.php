<?php

declare(strict_types=1);

namespace Onelegdev\Glyph;

use Illuminate\Contracts\Config\Repository;
use Onelegdev\Glyph\Mapping\IconMap;
use Onelegdev\Glyph\Sets\IconSet;
use Onelegdev\Glyph\Sets\SetRepository;

class Glyph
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
     * application's `glyph.map` over it, reading names through each set's
     * manifest.
     */
    public function map(): IconMap
    {
        return IconMap::fromArray(
            require dirname(__DIR__).'/resources/maps/core.php',
            $this->config->get('glyph.map'),
            $this->sets->manifests(),
        );
    }
}
