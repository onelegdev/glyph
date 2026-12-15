<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Tests;

use Flux\FluxServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Livewire\LivewireServiceProvider;
use Onelegdev\Glyph\GlyphServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    private ?string $workspace = null;

    protected function setUp(): void
    {
        parent::setUp();

        // No test reaches the network: sources are read from fixtures, or from
        // responses a test fakes.
        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [
            LivewireServiceProvider::class,
            FluxServiceProvider::class,
            GlyphServiceProvider::class,
        ];
    }

    /**
     * A directory of this test's own for the icons it writes, the sets it
     * caches and the views it compiles, removed afterwards.
     *
     * Tests run in parallel, and `glyph:add` clears compiled views, so nothing
     * a test writes may be somewhere another test reads.
     */
    protected function workspace(): string
    {
        if ($this->workspace !== null) {
            return $this->workspace;
        }

        $workspace = sys_get_temp_dir().'/onelegdev-icons-'.bin2hex(random_bytes(8));

        config([
            'glyph.path' => $workspace.'/views/flux/icon',
            'glyph.cache' => $workspace.'/cache',
            'view.compiled' => $workspace.'/compiled',
        ]);

        $this->beforeApplicationDestroyed(function () use ($workspace): void {
            (new Filesystem)->deleteDirectory($workspace);
        });

        return $this->workspace = $workspace;
    }
}
