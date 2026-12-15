<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Sources;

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
 * year, and the registry states an integrity hash, which is checked here. The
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
        [$version, $url, $integrity] = $this->locate();

        $response = Http::withHeaders(['User-Agent' => 'onelegdev/icons'])
            ->timeout(120)
            ->retry(3, 200, throw: false)
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("Could not fetch [{$this->set}] from [{$this->package}@{$version}]: the registry answered {$response->status()}.");
        }

        $body = $response->body();

        $this->verify($body, $version, $integrity);

        $this->files->ensureDirectoryExists(dirname($archive));
        $this->files->put($archive, $body);

        return $version;
    }

    /**
     * What the registry says the version asked for is, and where it lives.
     *
     * @return array{0: string, 1: string, 2: string|null}
     */
    private function locate(): array
    {
        // A scoped name holds a slash, which is one path segment to the
        // registry and two to anything reading a URL.
        $name = str_replace('/', '%2f', $this->package);

        $response = Http::withHeaders(['User-Agent' => 'onelegdev/icons'])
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

        $dist = is_array($versions[$version]['dist'] ?? null) ? $versions[$version]['dist'] : [];
        $tarball = $dist['tarball'] ?? null;

        if (! is_string($tarball) || $tarball === '') {
            throw new RuntimeException("The npm registry lists no archive for [{$this->package}@{$version}], which [{$this->set}] is read from.");
        }

        $integrity = $dist['integrity'] ?? null;

        return [$version, $tarball, is_string($integrity) ? $integrity : null];
    }

    /**
     * Check the bytes against the hash the registry published for them.
     *
     * Everything downstream writes these bytes into an application, so a
     * mismatch stops the run. An old package that states no hash has nothing
     * to check.
     */
    private function verify(string $body, string $version, ?string $integrity): void
    {
        if ($integrity === null || ! str_starts_with($integrity, 'sha512-')) {
            return;
        }

        if (! hash_equals(substr($integrity, 7), base64_encode(hash('sha512', $body, true)))) {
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
