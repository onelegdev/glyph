<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Sets;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Onelegdev\Glyph\Sources\DirectorySource;
use Onelegdev\Glyph\Sources\GitHubSource;
use Onelegdev\Glyph\Sources\IconSource;
use Onelegdev\Glyph\Sources\NpmSource;

/**
 * The sets in `config('glyph.sets')`, and where each one is read from.
 *
 * Config is read on every call rather than once, so a set changed at run time
 * (by a test, or by `glyph:migrate` writing `glyph.set`) is the set used.
 * Manifests are the package's own files, so each is read once per process.
 */
final class SetRepository
{
    /**
     * A set name that can be a file name: the package's own sets all are.
     */
    private const string NAME = '/^[a-z0-9][a-z0-9_-]*$/';

    /**
     * Each manifest read so far, null where the package ships none.
     *
     * @var array<string, Manifest|null>
     */
    private array $manifests = [];

    public function __construct(
        private readonly Filesystem $files,
        private readonly Repository $config,
    ) {}

    /**
     * Whether a set name is safe as a file name and between quotes in PHP.
     */
    public static function isName(string $name): bool
    {
        return preg_match(self::NAME, $name) === 1;
    }

    /**
     * Every configured set, keyed by name.
     *
     * @return array<string, IconSet>
     */
    public function all(): array
    {
        $sets = [];

        foreach ($this->definitions() as $name => $definition) {
            $sets[$name] = IconSet::fromArray($name, $definition);
        }

        return $sets;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->definitions());
    }

    public function get(string $name): IconSet
    {
        $definitions = $this->definitions();

        if (! array_key_exists($name, $definitions)) {
            $known = implode('], [', array_keys($definitions));

            throw new InvalidArgumentException("No icon set named [{$name}] is configured. The configured sets are [{$known}].");
        }

        return IconSet::fromArray($name, $definitions[$name]);
    }

    /**
     * The name of the set this application draws from, `glyph.set`.
     */
    public function default(): string
    {
        $name = $this->config->get('glyph.set');

        if (! is_string($name) || ! $this->has($name)) {
            $shown = is_string($name) ? $name : get_debug_type($name);

            throw new InvalidArgumentException("[glyph.set] is [{$shown}], which is not one of [glyph.sets]. Name the set this application draws from.");
        }

        return $name;
    }

    /**
     * Where one set is read from on this run.
     *
     * `--from` wins whenever it is given. Otherwise the set says which package
     * or repository draws it, read at the version it pins or at `$version`.
     *
     * @param  bool  $whole  Whether the run reads the whole set (to list it), rather than a few drawings.
     */
    public function source(IconSet $set, ?string $from = null, ?string $version = null, bool $offline = false, bool $whole = false): IconSource
    {
        if ($from !== null) {
            if (! $this->files->isDirectory($from)) {
                throw new InvalidArgumentException("[{$from}] is not a directory to read [{$set->name}] from.");
            }

            return new DirectorySource($this->files, rtrim($from, '/'));
        }

        if ($set->npm !== null) {
            return new NpmSource(
                $this->files,
                $set->name,
                $set->npm,
                $version ?? (string) $set->version,
                $set->path,
                $this->cache(),
                $offline,
                $set->flatten,
            );
        }

        if ($set->repo !== null) {
            return new GitHubSource(
                $this->files,
                $set->name,
                $set->repo,
                $version ?? (string) $set->version,
                $set->path,
                $this->cache(),
                $offline,
                $whole,
                $set->flatten,
                // The pin says what the set's own ref is, and nothing about
                // another one asked for with --ref.
                $version === null ? $set->commit : null,
                $this->githubToken(),
            );
        }

        throw new InvalidArgumentException("Icon set [{$set->name}] names no [npm] package and no [repo], so there is nothing to fetch. Pass --from with a directory of its SVGs.");
    }

    /**
     * The manifest the package ships for a set, or null where it ships none.
     *
     * A manifest is of the release the package pins. An application that pins
     * another release reads the package's, whose `version` says which it is.
     */
    public function manifest(string $name): ?Manifest
    {
        if (! self::isName($name)) {
            return null;
        }

        if (array_key_exists($name, $this->manifests)) {
            return $this->manifests[$name];
        }

        return $this->manifests[$name] = $this->readManifest($name);
    }

    private function readManifest(string $name): ?Manifest
    {
        $path = $this->manifestPath($name);

        if (! $this->files->isFile($path)) {
            return null;
        }

        try {
            return Manifest::fromJson($this->files->get($path));
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException("The manifest of [{$name}] at [{$path}] could not be read. {$e->getMessage()}");
        }
    }

    /**
     * The manifest of every configured set the package ships one for.
     *
     * @return array<string, Manifest>
     */
    public function manifests(): array
    {
        $manifests = [];

        foreach (array_keys($this->definitions()) as $name) {
            $manifest = $this->manifest($name);

            if ($manifest !== null) {
                $manifests[$name] = $manifest;
            }
        }

        return $manifests;
    }

    /**
     * Where the package keeps the manifest of a set, `composer manifests`
     * writes it, and `manifest()` reads it.
     */
    public function manifestPath(string $name): string
    {
        // A set's name comes from config, but it is a file name here.
        if (! self::isName($name)) {
            throw new InvalidArgumentException("[{$name}] cannot name a manifest. A set is named in lower-case letters, digits, hyphens and underscores.");
        }

        return dirname(__DIR__, 2)."/resources/manifests/{$name}.json";
    }

    /**
     * Where fetched sets are cached, `glyph.cache`.
     */
    public function cache(): string
    {
        $cache = $this->config->get('glyph.cache');

        return is_string($cache) && $cache !== '' ? rtrim($cache, '/') : storage_path('framework/glyph');
    }

    /**
     * The token for GitHub's API, where one is configured.
     */
    private function githubToken(): ?string
    {
        $token = $this->config->get('glyph.github_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function definitions(): array
    {
        $sets = $this->config->get('glyph.sets');

        if (! is_array($sets)) {
            return [];
        }

        $definitions = [];

        foreach ($sets as $name => $definition) {
            if (is_string($name)) {
                $definitions[$name] = $definition;
            }
        }

        return $definitions;
    }
}
