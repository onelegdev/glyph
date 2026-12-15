<?php

declare(strict_types=1);

namespace Onelegdev\Icons\Scanning;

use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Onelegdev\Icons\Lockfile;
use Onelegdev\Icons\Sets\Manifest;
use Onelegdev\Icons\Sets\SetRepository;
use Onelegdev\Icons\Targets\Target;

/**
 * Which set an icon name is drawn from in this application.
 *
 * An icon file the application has says it first: the lockfile, for one this
 * package wrote, and otherwise the credit in its header, the way Flux's
 * `flux:icon` and the starter kit write it. Then Flux, which draws every
 * Heroicon itself. Then the manifests, the application's own set first. A name
 * none of them know is `custom`, and a migration leaves it alone.
 */
final class Classifier
{
    /**
     * A name no set draws, like a logo somebody drew by hand.
     */
    public const string CUSTOM = 'custom';

    /**
     * The set Flux draws its own icons from.
     */
    public const string FLUX_SET = 'hero';

    private const string NAME = '/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/';

    private ?Lockfile $lock = null;

    /**
     * @var array<string, string>
     */
    private array $classified = [];

    /**
     * What each set's credit is recognised by: the hosts in its notice.
     *
     * @var array<string, list<string>>|null
     */
    private ?array $credits = null;

    /**
     * @var array<string, Manifest>|null
     */
    private ?array $manifests = null;

    public function __construct(
        private readonly Filesystem $files,
        private readonly Target $target,
        private readonly SetRepository $sets,
        private readonly FluxInternals $flux,
    ) {}

    /**
     * The set a name is drawn from, or `custom`.
     */
    public function classify(string $name): string
    {
        return $this->classified[$name] ??= $this->lookup($name);
    }

    /**
     * The references, each with the set its name is drawn from. One whose
     * expression gives no name stays without one.
     *
     * @param  list<Reference>  $references
     * @return list<Reference>
     */
    public function classifyAll(array $references): array
    {
        return array_map(
            fn (Reference $reference): Reference => $reference->name === null
                ? $reference
                : $reference->withSet($this->classify($reference->name)),
            $references,
        );
    }

    /**
     * What draws a name: `app`, an icon file of the application's own; `flux`,
     * the one Flux ships; or `missing`, nothing, so it renders nothing.
     */
    public function drawnBy(string $name): string
    {
        return match (true) {
            $this->hasFile($name) => 'app',
            in_array($name, $this->flux->icons(), true) => 'flux',
            default => 'missing',
        };
    }

    /**
     * The set the application's icon file for a name says it draws: the
     * lockfile's, for one this package wrote, or the one its header credits.
     * Null where there is no file, or one that credits nothing, which is
     * somebody's own drawing.
     */
    public function credited(string $name): ?string
    {
        if (! $this->hasFile($name)) {
            return null;
        }

        return $this->lock()->get($name)['set'] ?? $this->credit($name);
    }

    /**
     * Whether this package wrote the application's icon file for a name.
     */
    public function written(string $name): bool
    {
        return $this->hasFile($name) && $this->lock()->get($name) !== null;
    }

    /**
     * The name the set draws a name's icon by: the same name, except for a
     * file this package wrote under another, like Lucide's `x` written as the
     * `x-mark` Flux asks for.
     */
    public function drawing(string $name): string
    {
        return $this->written($name) ? $this->lock()->get($name)['name'] ?? $name : $name;
    }

    private function lookup(string $name): string
    {
        if (preg_match(self::NAME, $name) !== 1) {
            return self::CUSTOM;
        }

        $set = $this->credited($name);

        if ($set !== null) {
            return $set;
        }

        if (in_array($name, $this->flux->icons(), true)) {
            return self::FLUX_SET;
        }

        foreach ($this->manifests() as $set => $manifest) {
            if ($manifest->resolve($name) !== null) {
                return $set;
            }
        }

        return self::CUSTOM;
    }

    private function hasFile(string $name): bool
    {
        return preg_match(self::NAME, $name) === 1 && $this->files->isFile($this->target->path($name));
    }

    /**
     * The set an icon file credits in its first Blade comment, like
     * `{{-- Credit: Lucide (https://lucide.dev) --}}`.
     */
    private function credit(string $name): ?string
    {
        if (preg_match('/\{\{--(.*?)--\}\}/s', $this->files->get($this->target->path($name)), $comment) !== 1) {
            return null;
        }

        foreach ($this->credits() as $set => $hosts) {
            foreach ($hosts as $host) {
                if (str_contains($comment[1], $host)) {
                    return $set;
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, list<string>>
     */
    private function credits(): array
    {
        if ($this->credits !== null) {
            return $this->credits;
        }

        $credits = [];

        foreach ($this->sets->all() as $name => $set) {
            preg_match_all('~https?://([^/\s)]+)~', $set->notice, $hosts);

            if ($hosts[1] !== []) {
                $credits[$name] = $hosts[1];
            }
        }

        return $this->credits = $credits;
    }

    /**
     * Every set's manifest, the application's own set first.
     *
     * @return array<string, Manifest>
     */
    private function manifests(): array
    {
        if ($this->manifests !== null) {
            return $this->manifests;
        }

        $manifests = $this->sets->manifests();

        try {
            $default = $this->sets->default();
        } catch (InvalidArgumentException) {
            $default = null;
        }

        if ($default !== null && isset($manifests[$default])) {
            $manifests = [$default => $manifests[$default]] + $manifests;
        }

        return $this->manifests = $manifests;
    }

    private function lock(): Lockfile
    {
        return $this->lock ??= Lockfile::read($this->files, $this->target->lockPath());
    }
}
