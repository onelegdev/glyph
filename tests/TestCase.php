<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Tests;

use Onelegdev\Icons\IconsServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            IconsServiceProvider::class,
        ];
    }
}
