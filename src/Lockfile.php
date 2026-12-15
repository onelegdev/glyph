<?php

declare(strict_types=1);

namespace Onelegdev\Glyph;

use Illuminate\Filesystem\Filesystem;
use Onelegdev\Glyph\Sources\IconSource;

/**
 * What this package has written, beside what it wrote.
 *
 * One entry per icon: the set it was drawn from, the release it was read at,
 * and a digest of the drawings. It is how a later run tells an icon this
 * package generated from one somebody drew by hand, and whether upstream has
 * moved since.
 *
 * An icon written under another name than the set draws it by, the way a
 * migration writes Lucide's `x` as the `x-mark` Flux asks for, also records
 * the set's own name for it.
 *
 * A set read from a repository also records the commit, since a tag can be
 * moved and the version alone would not show it.
 *
 * @phpstan-type Entry array{set: string, name?: string, version?: string, commit?: string, digest: string}
 */
final class Lockfile
{
    /**
     * @param  array<string, Entry>  $icons
     * @param  list<string>  $ignored
     */
    private function __construct(
        private readonly Filesystem $files,
        private readonly string $path,
        private array $icons,
        private readonly array $ignored = [],
    ) {}

    public static function read(Filesystem $files, string $path): self
    {
        $decoded = $files->exists($path) ? json_decode($files->get($path), true) : null;

        $icons = [];
        $ignored = [];

        // Keys are cast because PHP turns a numeric one into an integer, and
        // Bootstrap draws an icon called `123`.
        //
        // A name that is not an icon name is passed over: the lockfile is
        // edited in pull requests, and a key like `../../welcome` would have
        // `glyph:status --update` write over a view outside the icons.
        foreach (is_array($decoded) ? $decoded : [] as $name => $entry) {
            if (
                is_array($entry)
                && is_string($entry['set'] ?? null)
                && is_string($entry['digest'] ?? null)
                && IconName::isValid((string) $name)
                && (! isset($entry['name']) || (is_string($entry['name']) && IconName::isValid($entry['name'])))
            ) {
                $icons[(string) $name] = array_filter([
                    'set' => $entry['set'],
                    'name' => $entry['name'] ?? null,
                    'version' => is_string($entry['version'] ?? null) ? $entry['version'] : null,
                    'commit' => is_string($entry['commit'] ?? null) && preg_match('/^[0-9a-f]{40}$/', $entry['commit']) === 1 ? $entry['commit'] : null,
                    'digest' => $entry['digest'],
                ], fn (?string $value): bool => $value !== null);
            } else {
                $ignored[] = (string) $name;
            }
        }

        return new self($files, $path, $icons, $ignored);
    }

    /**
     * The entries that were passed over as read, by key: those that are not
     * whole, or whose names are not icon names. They are gone from the
     * lockfile once it is next saved.
     *
     * @return list<string>
     */
    public function ignored(): array
    {
        return $this->ignored;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * What was recorded for one icon, if this package wrote it.
     *
     * @return Entry|null
     */
    public function get(string $name): ?array
    {
        return $this->icons[$name] ?? null;
    }

    /**
     * Every icon this package wrote, by name.
     *
     * @return array<string, Entry>
     */
    public function all(): array
    {
        return $this->icons;
    }

    /**
     * Record one icon. A null version is a set read from a directory, which is
     * a release of nothing.
     *
     * @param  string|null  $drawing  The set's own name for the drawing, where the icon is written under another.
     * @param  string|null  $commit  The commit the drawing was cut from, where it came from a repository.
     */
    public function put(string $name, string $set, ?string $version, string $digest, ?string $drawing = null, ?string $commit = null): void
    {
        $entry = ['set' => $set];

        if ($drawing !== null && $drawing !== $name) {
            $entry['name'] = $drawing;
        }

        if ($version !== null) {
            $entry['version'] = $version;
        }

        // A version that is the commit already says it.
        if ($commit !== null && $commit !== $version) {
            $entry['commit'] = $commit;
        }

        $entry['digest'] = $digest;

        $this->icons[$name] = $entry;
    }

    /**
     * The commits recorded for one release of one set, which is more than one
     * only where its tag was moved between runs.
     *
     * @return list<string>
     */
    public function commits(string $set, string $version): array
    {
        $commits = [];

        foreach ($this->icons as $entry) {
            if ($entry['set'] === $set && ($entry['version'] ?? null) === $version && isset($entry['commit'])) {
                $commits[$entry['commit']] = true;
            }
        }

        return array_keys($commits);
    }

    /**
     * Forget one icon, whose file is gone.
     */
    public function forget(string $name): void
    {
        unset($this->icons[$name]);
    }

    /**
     * Write what is recorded, or remove the lockfile once nothing is.
     */
    public function save(): void
    {
        $contents = $this->contents();

        if ($contents === null) {
            $this->files->delete($this->path);

            return;
        }

        $this->files->ensureDirectoryExists(dirname($this->path));
        $this->files->put($this->path, $contents);
    }

    /**
     * What `save()` writes, or null where it would delete the lockfile since
     * it records nothing.
     */
    public function contents(): ?string
    {
        if ($this->icons === []) {
            return null;
        }

        ksort($this->icons, SORT_STRING);

        return json_encode($this->icons, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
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
