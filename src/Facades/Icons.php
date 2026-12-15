<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array<string, \Onelegdev\Icons\Sets\IconSet> sets()
 *
 * @see \Onelegdev\Icons\Icons
 */
class Icons extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Onelegdev\Icons\Icons::class;
    }
}
