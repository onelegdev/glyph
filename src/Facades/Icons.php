<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \Onelegdev\Icons\Icons
 */
class Icons extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Onelegdev\Icons\Icons::class;
    }
}
