<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Sources;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A set fetched from the npm registry.
 *
 * Nothing here runs npm. The registry is an HTTP endpoint that hands back a
 * gzipped tar, so there is no `node_modules` to create and nothing to install.
 *
 * A package is a published artefact where a repository is a working tree: it
 * holds the drawings rather than the project, a version is the same bytes next
 * year, and the registry states a hash for it, which is checked here: an
 * archive with no hash, or served over anything but https, is refused. The
 * cost is that a registry serves packages and nothing smaller, so every run
 * reads the whole package.
 */
final class NpmSource extends ArchiveSource
{
    /**
     * @param  string  $package  The package name, scoped or not: `@material-symbols/svg-400`.
     * @param  string  $version  An exact version, or a dist-tag such as `latest`.
     */
    public function __construct(
        Filesystem $files,
        string $set,
        private readonly string $package,
        string $version,
        string $path,
        string $base,
        bool $offline = false,
        bool $flatten = false,
    ) {
        parent::__construct($files, $set, $version, $path, $base, $offline, whole: true, flatten: $flatten);
    }

    /**
     * The version the package resolved to: `latest` says nothing a year from
     * now, so a dist-tag is pinned as the release behind it.
     */
    public function version(): string
    {
        return $this->resolved() ?? $this->reference;
    }

    /**
     * A package is a tarball, not a commit; the registry's hash is what pins it.
     */
    public function commit(): ?string
    {
        return null;
    }

    /**
     * Resolve the version, pull the tarball, and check it against the hash the
     * registry states for it.
     */
    protected function download(string $archive): string
    {
        [$version, $url, $algorithm, $digest] = $this->locate();

        // Streamed to disk rather than held as a string: a large package
        // would otherwise sit in memory once per copy of its bytes.
        $this->files->ensureDirectoryExists(dirname($archive));

        $response = Http::withHeaders(['User-Agent' => 'onelegdev/glyph'])
            ->timeout(120)
            ->retry(3, 200, throw: false)
            ->sink($archive)
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("Could not fetch [{$this->set}] from [{$this->package}@{$version}]: the registry answered {$response->status()}.");
        }

        $this->verify($archive, $version, $algorithm, $digest);

        return $version;
    }

    /**
     * What the registry says the version asked for is, where it lives, and
     * the hash it states for it.
     *
     * @return array{0: string, 1: string, 2: 'sha512'|'sha1', 3: string}
     */
    private function locate(): array
    {
        // A scoped name holds a slash, which is one path segment to the
        // registry and two to anything reading a URL.
        $name = str_replace('/', '%2f', $this->package);

        // The abbreviated document holds what is read here, the dist-tags and
        // each version's `dist`, without the readme and manifest of every
        // release, which for a set released often is most of the bytes.
        $response = Http::withHeaders([
            'User-Agent' => 'onelegdev/glyph',
            'Accept' => 'application/vnd.npm.install-v1+json; q=1.0, application/json; q=0.8',
        ])
            ->timeout(30)
            ->retry(3, 200, throw: false)
            ->get("https://registry.npmjs.org/{$name}");

        if (! $response->successful()) {
            throw new RuntimeException("Could not read [{$this->package}] from the npm registry for [{$this->set}]: it answered {$response->status()}.");
        }

        $document = $response->json();
        $versions = is_array($document['versions'] ?? null) ? $document['versions'] : [];
        $tags = is_array($document['dist-tags'] ?? null) ? $document['dist-tags'] : [];

        $version = isset($versions[$this->reference]) ? $this->reference : ($tags[$this->reference] ?? null);

        if (! is_string($version) || ! is_array($versions[$version] ?? null)) {
            throw new RuntimeException("The npm registry has no [{$this->reference}] of [{$this->package}] for [{$this->set}]. Name an exact version, or a tag such as [latest].");
        }

        // The registry's answer names the version every component is
        // stamped with, so it is held to what a version asked for is.
        if (! self::reference($version)) {
            throw new RuntimeException("The npm registry names [{$version}] as [{$this->reference}] of [{$this->package}], which is not a version, so [{$this->set}] was not fetched.");
        }

        $dist = is_array($versions[$version]['dist'] ?? null) ? $versions[$version]['dist'] : [];
        $tarball = $dist['tarball'] ?? null;

        if (! is_string($tarball) || $tarball === '') {
            throw new RuntimeException("The npm registry lists no archive for [{$this->package}@{$version}], which [{$this->set}] is read from.");
        }

        if (! str_starts_with($tarball, 'https://')) {
            throw new RuntimeException("The npm registry lists [{$tarball}] as the archive for [{$this->package}@{$version}], which is not an https URL, so [{$this->set}] was not fetched.");
        }

        return [$version, $tarball, ...$this->hash($dist, $version)];
    }

    /**
     * The strongest hash the registry states for a tarball: the sha512 in
     * `integrity`, else the sha1 in `shasum`, which every package has had
     * since before `integrity` existed.
     *
     * @param  array<mixed>  $dist
     * @return array{0: 'sha512'|'sha1', 1: string}
     */
    private function hash(array $dist, string $version): array
    {
        $integrity = is_string($dist['integrity'] ?? null) ? $dist['integrity'] : '';

        // Subresource integrity may list several hashes, space separated.
        foreach (preg_split('/\s+/', trim($integrity)) ?: [] as $entry) {
            if (str_starts_with($entry, 'sha512-') && strlen($entry) > 7) {
                return ['sha512', base64_encode((string) base64_decode(substr($entry, 7), true))];
            }
        }

        $shasum = $dist['shasum'] ?? null;

        if (is_string($shasum) && preg_match('/^[0-9a-f]{40}$/i', $shasum) === 1) {
            return ['sha1', strtolower($shasum)];
        }

        throw new RuntimeException("The npm registry states no hash for [{$this->package}@{$version}], so there is nothing to check its archive against and [{$this->set}] was not fetched.");
    }

    /**
     * Check the downloaded file against the hash the registry published for it.
     *
     * Everything downstream writes these bytes into an application, so a
     * mismatch stops the run.
     *
     * @param  'sha512'|'sha1'  $algorithm
     */
    private function verify(string $archive, string $version, string $algorithm, string $digest): void
    {
        $actual = $algorithm === 'sha512'
            ? base64_encode((string) hash_file('sha512', $archive, true))
            : (string) hash_file('sha1', $archive);

        if ($digest === '' || ! hash_equals($digest, $actual)) {
            throw new RuntimeException("The archive for [{$this->package}@{$version}] does not match the integrity hash the registry states for it, so [{$this->set}] was not unpacked.");
        }
    }

    /**
     * @return array<string, string>
     */
    protected function origin(): array
    {
        return ['npm' => $this->package, 'version' => $this->reference];
    }
}
