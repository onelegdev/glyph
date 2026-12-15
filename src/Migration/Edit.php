<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Migration;

/**
 * One name written in one place, and the name to write there instead.
 */
final readonly class Edit
{
    /**
     * @param  int  $offset  The byte the name starts at in the file.
     */
    public function __construct(
        public string $file,
        public int $offset,
        public int $line,
        public string $from,
        public string $to,
    ) {}
}
