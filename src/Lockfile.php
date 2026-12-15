<?php

declare(strict_types=1);

namespace Onelegdev\Icons;

use Illuminate\Filesystem\Filesystem;
use Onelegdev\Icons\Sources\IconSource;

/**
 * What this package has written, beside what it wrote.
 *
 * One entry per icon: the set it was drawn from, the release it was read at,
 * and a digest of the drawings. It is how a later run tells an icon this
 * package generated from one somebody drew by hand, and whether upstream has
 * moved since.
 */
final class Lockfile
{
    /**
     * @param  array<string, array{set: string, version?: string, digest: string}>  $icons
     */
    private function __construct(
        private readonly Filesystem $files,
        private readonly string $path,
        private array $icons,
    ) {}

    public static function read(Filesystem $files, string $path): self
    {
        $decoded = $files->exists($path) ? json_decode($files->get($path), true) : null;

        $icons = [];

        // Keys are cast because PHP turns a numeric one into an integer, and
        // Bootstrap draws an icon called `123`.
        foreach (is_array($decoded) ? $decoded : [] as $name => $entry) {
            if (is_array($entry) && is_string($entry['set'] ?? null) && is_string($entry['digest'] ?? null)) {
                $icons[(string) $name] = array_filter([
                    'set' => $entry['set'],
                    'version' => is_string($entry['version'] ?? null) ? $entry['version'] : null,
                    'digest' => $entry['digest'],
                ], fn (?string $value): bool => $value !== null);
            }
        }

        return new self($files, $path, $icons);
    }

    /**
     * What was recorded for one icon, if this package wrote it.
     *
     * @return array{set: string, version?: string, digest: string}|null
     */
    public function get(string $name): ?array
    {
        return $this->icons[$name] ?? null;
    }

    /**
     * Record one icon. A null version is a set read from a directory, which is
     * a release of nothing.
     */
    public function put(string $name, string $set, ?string $version, string $digest): void
    {
        $this->icons[$name] = $version === null
            ? ['set' => $set, 'digest' => $digest]
            : ['set' => $set, 'version' => $version, 'digest' => $digest];
    }

    public function save(): void
    {
        ksort($this->icons, SORT_STRING);

        $this->files->ensureDirectoryExists(dirname($this->path));
        $this->files->put($this->path, json_encode($this->icons, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    /**
     * The drawings behind one icon, boiled down to something comparable.
     *
     * Over the drawings rather than the generated file, because what a later
     * run asks is whether upstream moved. A file written by a newer version of
     * this package differs while the drawing behind it does not.
     *
     * @param  array<string, array{path: string, size: int}>  $cells
     */
    public static function digest(IconSource $source, array $cells): string
    {
        $parts = [];

        foreach ($cells as $cell => ['path' => $path]) {
            $parts[] = $cell.' '.hash('sha256', $source->get($path));
        }

        return hash('sha256', implode("\n", $parts));
    }
}
