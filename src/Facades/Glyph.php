<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array<string, \Onelegdev\Glyph\Sets\IconSet> sets()
 * @method static \Onelegdev\Glyph\Mapping\IconMap map()
 *
 * @see \Onelegdev\Glyph\Glyph
 */
class Glyph extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Onelegdev\Glyph\Glyph::class;
    }
}
