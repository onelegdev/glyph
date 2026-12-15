<?php

declare(strict_types=1);

namespace Onelegdev\Glyph\Sources;

use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Phar;
use PharData;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

/**
 * A set fetched as one archive, then cached and read locally.
 *
 * What is the same whoever serves the bytes lives here: the cache, the
 * unpacking and its refusal to write outside itself, the flattening of a set
 * filed in folders its names do not mention, and the refusal to open an archive
 * PHP has no memory for. A subclass says where the archive comes from and what
 * a release of it is called.
 *
 * Nothing here runs when a page renders. A generated icon is bytes on disk with
 * the licence and the release written into its header.
 */
abstract class ArchiveSource implements IconSource
{
    /**
     * Paths that came back missing, so a second cell that resolves to the same
     * missing drawing does not ask again.
     *
     * @var array<string, true>
     */
    protected array $missing = [];

    /**
     * What the cache holds, as recorded beside it.
     *
     * @var array<string, string|bool>|null
     */
    private ?array $meta = null;

    private ?DirectorySource $directory = null;

    /**
     * @param  string  $set  The set's name in `glyph.sets`, for anything this has to say out loud.
     * @param  string  $reference  The release asked for: a version for a package, a tag, branch or commit for a repository.
     * @param  string  $path  The subdirectory of the archive the set lives in, if any.
     * @param  string  $base  Where fetched sets are cached.
     * @param  bool  $offline  Refuse to fetch, and answer from the cache or not at all.
     * @param  bool  $whole  Whether this run reads the entire set, which is one request rather than one per drawing.
     * @param  bool  $flatten  Whether the set's own folders under `path` are collapsed into one on the way in.
     */
    public function __construct(
        protected readonly Filesystem $files,
        protected readonly string $set,
        protected readonly string $reference,
        protected readonly string $path,
        protected readonly string $base,
        protected readonly bool $offline = false,
        protected readonly bool $whole = true,
        protected readonly bool $flatten = false,
    ) {
        if (! self::reference($this->reference)) {
            throw new InvalidArgumentException("[{$this->reference}] is not a version or ref to read [{$this->set}] at. Use letters, digits, [.], [_], [-], [+] and [/], without [..].");
        }

        // Checked now rather than at the first read: a run that quietly wrote
        // nothing because the cache was cold is what `--offline` exists to
        // make impossible.
        if ($this->offline && ! $this->complete()) {
            throw new RuntimeException("No cached copy of [{$this->set}] at [{$this->reference}] to work from, and --offline forbids fetching one. Drop --offline, or pass --from with a local copy.");
        }
    }

    /**
     * Whether a string can be a version or ref: a semver, a dist-tag, a
     * branch, a tag or a commit.
     *
     * It goes into URLs and into the header of every generated component, so
     * nothing that could end a path segment, a query or a Blade comment.
     */
    public static function reference(string $reference): bool
    {
        return preg_match('~^[A-Za-z0-9._+-]+(?:/[A-Za-z0-9._+-]+)*$~', $reference) === 1
            && ! str_contains($reference, '..');
    }

    /**
     * Fetch the archive to a path, and say which release it turned out to be.
     */
    abstract protected function download(string $archive): ?string;

    /**
     * What the cache records about where its bytes came from.
     *
     * @return array<string, string>
     */
    abstract protected function origin(): array;

    /**
     * Fetch one drawing on its own, where the source can.
     *
     * A repository serves raw files, so adding one icon need not pull the whole
     * set. A registry serves packages and nothing smaller, and keeps this
     * answer.
     */
    protected function fetchOne(string $path): bool
    {
        return false;
    }

    public function has(string $path): bool
    {
        if ($this->whole || $this->complete()) {
            $this->fetchSet();

            return $this->directory()->has($path);
        }

        if ($this->directory()->has($path)) {
            return true;
        }

        if (isset($this->missing[$path])) {
            return false;
        }

        return $this->fetchOne($path);
    }

    public function get(string $path): string
    {
        return $this->directory()->get($path);
    }

    /**
     * @return list<string>
     */
    public function names(string $directory): array
    {
        // A raw file fetch has no listing, so this always costs the whole set.
        $this->fetchSet();

        return $this->directory()->names($directory);
    }

    /**
     * How much of this release is cached: `complete`, `partial` (drawings
     * fetched one at a time) or `empty`.
     */
    public function cacheStatus(): string
    {
        return match (true) {
            $this->complete() => 'complete',
            $this->meta() !== [] => 'partial',
            default => 'empty',
        };
    }

    /**
     * The release the cache recorded when it was filled, if any.
     */
    protected function resolved(): ?string
    {
        $resolved = $this->meta()['resolved'] ?? null;

        return is_string($resolved) && $resolved !== '' ? $resolved : null;
    }

    /**
     * Whether the whole set is unpacked and can be read without asking anyone.
     */
    protected function complete(): bool
    {
        return ($this->meta()['complete'] ?? false) === true;
    }

    /**
     * Fetch and unpack the whole set, unless that has already happened.
     */
    protected function fetchSet(): void
    {
        if ($this->complete()) {
            return;
        }

        // Fetched and unpacked beside the cache under a name of this run's
        // own, then moved into place whole. An archive that is refused or
        // fails halfway leaves nothing behind for a later read to find, and
        // two runs filling the same cache do not write into each other's
        // files.
        $root = $this->root();
        $run = $root.'.'.bin2hex(random_bytes(6));
        $archive = $run.'.tar.gz';
        $staging = $run.'.partial';

        try {
            $resolved = $this->download($archive);

            $this->unpack($archive, $staging);

            // Moving in and recording it is one step under the lock, read
            // again inside it: a run that finished first has filled the cache
            // with the same release, and this one keeps that copy.
            $this->locked(function () use ($root, $staging, $resolved): void {
                $this->meta = null;

                if ($this->complete()) {
                    return;
                }

                $this->replace($root, $staging);
                $this->record($resolved, complete: true);
            });
        } finally {
            $this->discard($archive);
            $this->files->deleteDirectory($staging);
        }
    }

    /**
     * Run a change to the cache while no other run changes it.
     *
     * An exclusive `flock` on a file beside the cache, held only for the move
     * and the record: the downloads themselves run side by side.
     */
    private function locked(callable $change): void
    {
        $this->files->ensureDirectoryExists(dirname($this->root()));

        $handle = fopen($this->root().'.lock', 'c');

        if ($handle === false || ! flock($handle, LOCK_EX)) {
            throw new RuntimeException("Could not lock the cache of [{$this->set}] at [{$this->root()}].");
        }

        try {
            $change();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Unpack the archive into the cache, keeping only the set's own subtree.
     *
     * Entries are written one at a time rather than through
     * `PharData::extractTo()`. A repository is a whole project and a set is one
     * directory of it, and writing is the dangerous half: an archive is the one
     * input here that can name where it wants to be put.
     */
    private function unpack(string $archive, string $root): void
    {
        if (! extension_loaded('phar')) {
            throw new RuntimeException("Unpacking [{$this->set}] needs PHP's phar extension, which is not loaded. Pass --from with a local copy instead.");
        }

        $this->affordable($archive);

        try {
            $iterator = new RecursiveIteratorIterator(new PharData($archive));
        } catch (Throwable $e) {
            throw new RuntimeException("The archive for [{$this->set}] at [{$this->reference}] could not be read: {$e->getMessage()}");
        }

        $written = 0;
        $from = [];

        foreach ($iterator as $file) {
            $entry = str_replace('\\', '/', $iterator->getSubPathname());

            if (str_starts_with($entry, '/') || in_array('..', explode('/', $entry), true)) {
                throw new RuntimeException("The archive for [{$this->set}] holds an entry that points outside it: [{$entry}].");
            }

            // Every archive wraps its contents in one directory (`package/` on
            // npm, `{repo}-{ref}/` on GitHub), which is not part of the set.
            $within = (string) preg_replace('#^[^/]+/#', '', $entry);

            if ($within === '' || ! $this->wanted($within)) {
                continue;
            }

            $target = $this->target($within);

            // Two drawings landing on one filename is how flattening could lose
            // one without a word, so it is refused with both names.
            if (isset($from[$target]) && $from[$target] !== $within) {
                throw new RuntimeException("Flattening [{$this->set}] would put [{$within}] and [{$from[$target]}] in the same place. The set's file names are not unique across its folders, so it cannot be read flat.");
            }

            $from[$target] = $within;

            $this->files->ensureDirectoryExists(dirname($root.'/'.$target));
            $this->files->put($root.'/'.$target, (string) $file->getContent());

            // The licence rides along with the set but is not part of it,
            // so an archive holding only a licence holds no set.
            if (! self::licence($within)) {
                $written++;
            }
        }

        if ($written === 0) {
            throw new RuntimeException("The archive for [{$this->set}] at [{$this->reference}] held nothing under [{$this->path}].");
        }
    }

    /**
     * Put a fully unpacked set where the cache is read from.
     *
     * Whatever was there, drawings fetched one at a time, is moved aside
     * first and dropped once the new tree is in place: `rename()` will not
     * put a directory over one that holds files.
     */
    private function replace(string $root, string $staging): void
    {
        $previous = $staging.'.previous';

        if ($this->files->isDirectory($root) && ! $this->files->move($root, $previous)) {
            throw new RuntimeException("Could not move the old cache of [{$this->set}] at [{$root}] aside to replace it.");
        }

        if (! $this->files->move($staging, $root)) {
            if ($this->files->isDirectory($previous)) {
                $this->files->move($previous, $root);
            }

            throw new RuntimeException("Could not move the unpacked [{$this->set}] into its cache at [{$root}].");
        }

        $this->files->deleteDirectory($previous);
    }

    /**
     * Delete a fetched archive, and PHP's memory of it.
     *
     * Not `unlink` alone: PHP keeps every archive it has opened in memory,
     * keyed by filename, for the life of the process. `Phar::unlinkArchive()`
     * clears both, but refuses a file phar cannot read, such as a download
     * that was refused for its hash, so that one is deleted plainly.
     */
    private function discard(string $archive): void
    {
        if (! $this->files->exists($archive)) {
            return;
        }

        try {
            Phar::unlinkArchive($archive);
        } catch (Throwable) {
            $this->files->delete($archive);
        }
    }

    /**
     * Refuse an archive PHP has no room to open.
     *
     * `PharData` reads the whole archive into memory, so one larger than what
     * is left of `memory_limit` kills the process mid-unpack. This says so
     * first, in numbers. It compares the compressed size, which is optimistic,
     * so it only fires where the attempt was hopeless.
     */
    private function affordable(string $archive): void
    {
        $limit = $this->limit();

        if ($limit === null) {
            return;
        }

        $size = $this->files->size($archive);
        $spare = $limit - memory_get_usage(true);

        if ($size <= $spare) {
            return;
        }

        $megabytes = static fn (int $bytes): string => number_format($bytes / 1048576, 0).'MB';

        throw new RuntimeException("The archive for [{$this->set}] is {$megabytes($size)} and PHP has about {$megabytes(max($spare, 0))} of its memory_limit left to unpack it in. Raise memory_limit, or pass --from with a local copy.");
    }

    /**
     * The `memory_limit` in bytes, or null where there is none.
     */
    private function limit(): ?int
    {
        $limit = trim((string) ini_get('memory_limit'));

        if ($limit === '' || $limit === '-1') {
            return null;
        }

        $units = ['k' => 1024, 'm' => 1048576, 'g' => 1073741824];

        return (int) $limit * ($units[strtolower(substr($limit, -1))] ?? 1);
    }

    /**
     * Where one entry is written, relative to the cache root.
     *
     * The archive's own layout, except in a flattening set, where the folders
     * under `path` are dropped and the file name kept: `icons/System/close-line.svg`
     * lands as `icons/close-line.svg`.
     */
    private function target(string $within): string
    {
        return $this->flatten && $this->path !== '' && str_starts_with($within, $this->path.'/')
            ? $this->path.'/'.basename($within)
            : $within;
    }

    /**
     * Whether an entry is part of this set, or the rest of the archive.
     *
     * A licence at the root travels with the drawings it covers, in whatever
     * case it is spelled (Remix Icon's is `License`). Only at the root: Tabler
     * draws an icon called `license`, and that is a drawing, not the terms.
     */
    private function wanted(string $within): bool
    {
        if (self::licence($within)) {
            return true;
        }

        return $this->path === '' || str_starts_with($within, $this->path.'/');
    }

    /**
     * Whether an entry is the licence at the top of the archive.
     */
    private static function licence(string $within): bool
    {
        return ! str_contains($within, '/') && str_starts_with(strtoupper($within), 'LICENSE');
    }

    /**
     * Record what the cache now holds, so a later run knows without looking.
     */
    protected function remember(?string $resolved, bool $complete): void
    {
        $this->locked(function () use ($resolved, $complete): void {
            // A whole set another run put in place meanwhile stays whole.
            $this->meta = null;

            $this->record($resolved, $complete || $this->complete());
        });
    }

    /**
     * Write the record, with the lock already held.
     */
    private function record(?string $resolved, bool $complete): void
    {
        $this->ignore();

        $meta = array_filter([
            ...$this->origin(),
            'resolved' => $resolved ?? $this->resolved(),
            'complete' => $complete,
        ], fn (string|bool|null $value): bool => $value !== null);

        $this->files->ensureDirectoryExists(dirname($this->root()));
        $this->files->put($this->root().'.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        $this->meta = $meta;
    }

    /**
     * Keep the cache out of the application's history.
     *
     * It is a copy of somebody else's files that exists to save fetching them
     * twice. The pattern covers the `.gitignore` itself, so there is nothing
     * here to commit at all.
     */
    private function ignore(): void
    {
        $path = rtrim($this->base, '/').'/.gitignore';

        if ($this->files->exists($path)) {
            return;
        }

        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, "*\n");
    }

    /**
     * @return array<string, string|bool>
     */
    private function meta(): array
    {
        if ($this->meta !== null) {
            return $this->meta;
        }

        $path = $this->root().'.json';

        $decoded = $this->files->exists($path)
            ? json_decode($this->files->get($path), true)
            : null;

        $meta = [];

        foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
            if (is_string($key) && (is_string($value) || is_bool($value))) {
                $meta[$key] = $value;
            }
        }

        return $this->meta = $meta;
    }

    /**
     * Read the cache the way any directory is read, rooted at the set's path.
     */
    private function directory(): DirectorySource
    {
        return $this->directory ??= new DirectorySource(
            $this->files,
            rtrim($this->root().'/'.$this->path, '/'),
        );
    }

    /**
     * What tells one release's cache from another's: the reference asked for.
     */
    protected function cacheKey(): string
    {
        return $this->reference;
    }

    /**
     * Where this set at this release is cached.
     *
     * A branch name can hold a slash and `--ref` can say `..`, so the reference
     * is flattened rather than trusted to be one path segment.
     */
    protected function root(): string
    {
        $reference = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $this->cacheKey()), '.') ?: '-';

        return rtrim($this->base, '/')."/{$this->set}/{$reference}";
    }
}
