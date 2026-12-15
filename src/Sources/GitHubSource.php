<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Sources;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * A set fetched from the repository that draws it.
 *
 * Two ways in, because two kinds of run want different things:
 *
 * - The tarball, `codeload.github.com/{repo}/tar.gz/{ref}`, is one request for
 *   the whole set. It is the only form that can list the set, which searching
 *   needs, and it keeps a run that reads many icons off the rate limiter.
 * - Raw files, `raw.githubusercontent.com/{repo}/{ref}/{path}`, for the few
 *   names typed on the command line. A 404 there means the cell has no
 *   drawing, which is an answer the matrix already models.
 */
final class GitHubSource extends ArchiveSource
{
    /**
     * Whether this run has asked GitHub which commit the ref is, and what it
     * said.
     */
    private bool $lookedUp = false;

    private ?string $lookup = null;

    /**
     * @param  string  $repo  `owner/name` on GitHub.
     * @param  string  $ref  A tag, a branch or a commit.
     * @param  string|null  $pinned  The commit `$ref` must be, where the config pins one.
     * @param  string|null  $token  A token for GitHub's API, which allows 60 requests an hour without one.
     */
    public function __construct(
        Filesystem $files,
        string $set,
        private readonly string $repo,
        string $ref,
        string $path,
        string $base,
        bool $offline = false,
        bool $whole = false,
        bool $flatten = false,
        private readonly ?string $pinned = null,
        private readonly ?string $token = null,
    ) {
        if (preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', $repo) !== 1 || str_contains($repo, '..')) {
            throw new InvalidArgumentException("Icon set [{$set}] reads the repository [{$repo}], which is not an [owner/name] on GitHub.");
        }

        // A flattening set has no path a raw fetch could ask for until the
        // archive is in hand, so it is always read whole.
        parent::__construct($files, $set, $ref, $path, $base, $offline, $whole || $flatten, $flatten);
    }

    /**
     * The tag when the set is read at a release, and otherwise the commit the
     * ref resolved to: a branch moves, so naming it pins nothing.
     */
    public function version(): string
    {
        if (self::release($this->reference)) {
            return $this->reference;
        }

        return $this->pinned ?? $this->resolved() ?? $this->reference;
    }

    /**
     * The commit the drawings are cut from, which is what a tag can be moved
     * away from: the pin, what the cache recorded, or what GitHub says now.
     */
    public function commit(): ?string
    {
        return $this->pinned ?? $this->resolved() ?? $this->resolve();
    }

    /**
     * Pull the repository's archive, and read the commit out of it.
     *
     * A pinned set is pulled at its commit, which no one can move. A tag is
     * pulled as a tag and held to the commit the cache already recorded for
     * it, so a partial cache is not topped up from another commit.
     */
    protected function download(string $archive): ?string
    {
        $at = $this->pinned ?? $this->reference;

        // Streamed to disk rather than held as a string: a repository's
        // archive is the whole project, not just the set.
        $this->files->ensureDirectoryExists(dirname($archive));

        $response = Http::withHeaders(['User-Agent' => 'onelegdev/glyph'])
            ->timeout(120)
            ->retry(3, 200, throw: false)
            ->sink($archive)
            ->get("https://codeload.github.com/{$this->repo}/tar.gz/".self::encode($at));

        if (! $response->successful()) {
            throw new RuntimeException("Could not fetch [{$this->set}] from [{$this->repo}] at [{$at}]: GitHub answered {$response->status()}.");
        }

        $commit = $this->cutFrom($archive);

        if ($this->pinned !== null) {
            if ($commit !== null && $commit !== $this->pinned) {
                throw new RuntimeException("The archive of [{$this->repo}] fetched for [{$this->set}] was cut from [{$commit}], not the pinned commit [{$this->pinned}].");
            }

            return $this->pinned;
        }

        $known = $this->resolved();

        if (self::release($this->reference) && $commit !== null && $known !== null && $known !== $commit) {
            throw self::moved($this->set, $this->reference, $known, $commit, 'when it was cached');
        }

        return $commit;
    }

    /**
     * The error for a tag that now names another commit than it did before.
     *
     * Not a warning: the drawings behind the tag are no longer the ones that
     * were read, and nobody has looked at the new ones. Pinning the commit is
     * how to say the move is expected.
     */
    public static function moved(string $set, string $tag, string $was, string $now, string $when): RuntimeException
    {
        return new RuntimeException("[{$set}] {$tag} now points at commit [{$now}], but it pointed at [{$was}] {$when}. The tag was moved, so the drawings may not be the release you reviewed. If the move is expected, pin it with 'commit' => '{$now}' on the set in config/glyph.php.");
    }

    /**
     * Fetch one drawing, and say whether there was one to fetch.
     *
     * No retry: a 404 is how a cell with no drawing reports itself, and
     * retrying it would turn a name the set does not have into a dozen
     * requests.
     */
    protected function fetchOne(string $path): bool
    {
        $within = ltrim($this->path.'/'.$path, '/');

        // Read at the commit where it is known, so every drawing in a partial
        // cache is from the one commit the cache records, however the tag
        // moves between them.
        $commit = $this->commit();
        $at = $commit ?? $this->reference;

        $response = Http::withHeaders(['User-Agent' => 'onelegdev/glyph'])
            ->timeout(30)
            ->get("https://raw.githubusercontent.com/{$this->repo}/".self::encode($at).'/'.self::encode($within));

        if ($response->status() === 404) {
            $this->missing[$path] = true;

            return false;
        }

        if (! $response->successful()) {
            throw new RuntimeException("Could not fetch [{$within}] from [{$this->repo}] at [{$this->reference}]: GitHub answered {$response->status()}.");
        }

        $target = $this->root().'/'.$within;

        $this->files->ensureDirectoryExists(dirname($target));
        $this->files->put($target, $response->body());

        $this->remember($commit, complete: false);

        return true;
    }

    /**
     * A pinned set is cached by its commit, so a cache filled from wherever
     * the tag pointed before is not read as the pin.
     */
    protected function cacheKey(): string
    {
        return $this->pinned ?? $this->reference;
    }

    /**
     * @return array<string, string>
     */
    protected function origin(): array
    {
        return ['repo' => $this->repo, 'ref' => $this->reference];
    }

    /**
     * A ref or a path as URL segments, each encoded and the slashes kept.
     */
    private static function encode(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }

    /**
     * Whether a ref names a release, which is pinned as it is.
     */
    private static function release(string $ref): bool
    {
        return preg_match('/^v?\d+(\.\d+)*([-+][0-9A-Za-z.-]+)?$/', $ref) === 1;
    }

    /**
     * The commit an archive was cut from.
     *
     * `git archive` writes it into the pax global header, which GitHub's
     * tarballs carry, so it is in the first block of bytes and costs no request
     * to a rate-limited API. Read as a stream, so a large archive is not
     * inflated to look at two kilobytes.
     */
    private function cutFrom(string $archive): ?string
    {
        $handle = @gzopen($archive, 'rb');

        if ($handle === false) {
            return null;
        }

        $header = (string) gzread($handle, 2048);

        gzclose($handle);

        return preg_match('/comment=([0-9a-f]{40})/', $header, $matches) === 1
            ? $matches[1]
            : null;
    }

    /**
     * The commit behind a ref, for a run that never pulled an archive.
     *
     * Asked once a run, for a tag as much as a branch: a tag can be moved too.
     * A failure is tolerated: a caller out of API requests still gets the
     * icon, read at the ref, with no commit recorded.
     */
    private function resolve(): ?string
    {
        if ($this->lookedUp) {
            return $this->lookup;
        }

        $this->lookedUp = true;

        if (preg_match('/^[0-9a-f]{40}$/', $this->reference) === 1) {
            return $this->lookup = $this->reference;
        }

        if ($this->offline) {
            return null;
        }

        $request = Http::withHeaders([
            'User-Agent' => 'onelegdev/glyph',
            'Accept' => 'application/vnd.github.sha',
        ])->timeout(15);

        // Only the API counts requests against an address, so only the API
        // is sent the token.
        if ($this->token !== null && $this->token !== '') {
            $request = $request->withToken($this->token);
        }

        try {
            $response = $request->get("https://api.github.com/repos/{$this->repo}/commits/".self::encode($this->reference));
        } catch (Throwable) {
            return null;
        }

        $sha = trim($response->body());

        return $this->lookup = $response->successful() && preg_match('/^[0-9a-f]{40}$/', $sha) === 1 ? $sha : null;
    }
}
