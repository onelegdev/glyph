<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Scanning;

use Composer\InstalledVersions;

/**
 * What Flux and Flux Pro draw themselves, which a project's own files do not
 * show.
 *
 * Their components ask for icons by Heroicons name, and the map's `used_by`
 * says which. A few draw an icon as inline SVG instead, which no icon file
 * reaches. Only names are kept here, never code from either package.
 */
final class FluxInternals
{
    /**
     * Where Flux and Flux Pro draw icons inline, and what those icons are.
     *
     * Written against livewire/flux 2.22 and the Flux Pro release that goes
     * with it. The `flux` entries are checked against the installed Flux by
     * FluxInternalsTest; Flux Pro is not a dev dependency, so its entries need
     * checking by hand when Flux Pro changes.
     */
    public const array INLINE = [
        'flux' => [
            'toast' => 'status icons, action spinner and close button',
            'sidebar.collapse' => 'collapse toggle',
        ],
        'flux-pro' => [
            'editor' => 'toolbar',
            'calendar' => 'previous and next arrows',
            'date-picker' => 'previous and next arrows',
        ],
    ];

    /**
     * Each package by the name the map's `used_by` gives it.
     */
    private const array PACKAGES = ['flux' => 'livewire/flux', 'flux-pro' => 'livewire/flux-pro'];

    /**
     * @var list<string>|null
     */
    private ?array $icons = null;

    /**
     * @param  list<string>|null  $packages  Which of `flux` and `flux-pro` the application has. Read from Composer when null.
     * @param  string|null  $stubs  The directory Flux keeps its own icons in. Read from Composer when null.
     */
    public function __construct(
        private ?array $packages = null,
        private readonly ?string $stubs = null,
    ) {}

    /**
     * Which of `flux` and `flux-pro` the application has.
     *
     * @return list<string>
     */
    public function packages(): array
    {
        return $this->packages ??= array_keys(array_filter(
            self::PACKAGES,
            fn (string $package): bool => InstalledVersions::isInstalled($package),
        ));
    }

    /**
     * Every icon Flux ships, which an application draws without generating
     * one: the Heroicons, and Flux's own spinner.
     *
     * @return list<string>
     */
    public function icons(): array
    {
        if ($this->icons !== null) {
            return $this->icons;
        }

        $stubs = $this->stubs ?? $this->installedStubs();

        $icons = [];

        foreach ($stubs === null ? [] : (glob($stubs.'/*.blade.php') ?: []) as $path) {
            $name = basename($path, '.blade.php');

            // `index` is `<flux:icon>` itself.
            if ($name !== 'index') {
                $icons[] = $name;
            }
        }

        sort($icons, SORT_STRING);

        return $this->icons = $icons;
    }

    /**
     * What the application's Flux packages draw inline, component by component.
     *
     * @return array<string, array<string, string>>
     */
    public function inline(): array
    {
        return array_intersect_key(self::INLINE, array_flip($this->packages()));
    }

    private function installedStubs(): ?string
    {
        if (! InstalledVersions::isInstalled(self::PACKAGES['flux'])) {
            return null;
        }

        $path = InstalledVersions::getInstallPath(self::PACKAGES['flux']);

        return $path === null ? null : $path.'/stubs/resources/views/flux/icon';
    }
}
