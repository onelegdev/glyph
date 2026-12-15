<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Console\Commands\Concerns;

use Illuminate\Console\Command;

/**
 * @mixin Command
 */
trait ReadsOptions
{
    /**
     * An option's value, or null where it was not given.
     */
    protected function text(string $option): ?string
    {
        $value = $this->option($option);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
