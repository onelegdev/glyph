<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Sources;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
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
     * @param  string  $repo  `owner/name` on GitHub.
     * @param  string  $ref  A tag, a branch or a commit.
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
    ) {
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

        return $this->resolved() ?? $this->reference;
    }

    /**
     * Pull the repository's archive, and read the commit out of it.
     */
    protected function download(string $archive): ?string
    {
        $response = Http::withHeaders(['User-Agent' => 'onelegdev/icons'])
            ->timeout(120)
            ->retry(3, 200, throw: false)
            ->get("https://codeload.github.com/{$this->repo}/tar.gz/{$this->reference}");

        if (! $response->successful()) {
            throw new RuntimeException("Could not fetch [{$this->set}] from [{$this->repo}] at [{$this->reference}]: GitHub answered {$response->status()}.");
        }

        $this->files->ensureDirectoryExists(dirname($archive));
        $this->files->put($archive, $response->body());

        return $this->commit($archive);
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

        $response = Http::withHeaders(['User-Agent' => 'onelegdev/icons'])
            ->timeout(30)
            ->get("https://raw.githubusercontent.com/{$this->repo}/{$this->reference}/{$within}");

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

        $this->remember($this->resolve(), complete: false);

        return true;
    }

    /**
     * @return array<string, string>
     */
    protected function origin(): array
    {
        return ['repo' => $this->repo, 'ref' => $this->reference];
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
    private function commit(string $archive): ?string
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
     * Only asked where the ref is not a release, since a tag is pinned as it
     * is. A failure is tolerated: a caller out of API requests still gets the
     * icon, pinned to the ref instead of the commit.
     */
    private function resolve(): ?string
    {
        if (self::release($this->reference) || $this->resolved() !== null) {
            return null;
        }

        if (preg_match('/^[0-9a-f]{40}$/', $this->reference) === 1) {
            return $this->reference;
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'onelegdev/icons',
                'Accept' => 'application/vnd.github.sha',
            ])->timeout(15)->get("https://api.github.com/repos/{$this->repo}/commits/{$this->reference}");
        } catch (Throwable) {
            return null;
        }

        $sha = trim($response->body());

        return $response->successful() && preg_match('/^[0-9a-f]{40}$/', $sha) === 1 ? $sha : null;
    }
}
