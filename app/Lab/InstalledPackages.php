<?php

declare(strict_types=1);

namespace App\Lab;

/**
 * What the lab actually has installed, read from its two lockfiles.
 *
 * The lockfiles, not the manifests: `composer.json` says what is ACCEPTABLE,
 * the lock says what was CHOSEN, and the index is a claim about the latter.
 */
final class InstalledPackages
{
    /** @param array<string,string> $versions package name => version, no leading `v` */
    private function __construct(private array $versions) {}

    /**
     * Both paths default to the app's own lockfiles.
     *
     * Four call sites were repeating `base_path('composer.lock')` and its npm
     * twin, which is four places to change one fact. A test that wants other
     * lockfiles still passes them.
     */
    public static function fromLocks(?string $composerLock = null, ?string $npmLock = null): self
    {
        $composerLock ??= base_path('composer.lock');
        $npmLock ??= base_path('package-lock.json');

        $versions = [];

        $composer = json_decode((string) file_get_contents($composerLock), true, flags: JSON_THROW_ON_ERROR);
        foreach ([...($composer['packages'] ?? []), ...($composer['packages-dev'] ?? [])] as $package) {
            $versions[$package['name']] = self::normalize($package['version']);
        }

        $npm = json_decode((string) file_get_contents($npmLock), true, flags: JSON_THROW_ON_ERROR);
        foreach ($npm['packages'] ?? [] as $path => $package) {
            // Top level only: that is the copy the app resolves. A nested copy
            // at another version belongs to whatever depends on it.
            if (! str_starts_with($path, 'node_modules/')) {
                continue;
            }
            $name = substr($path, strlen('node_modules/'));
            if (str_contains($name, 'node_modules/')) {
                continue;
            }
            $versions[$name] = self::normalize((string) ($package['version'] ?? ''));
        }

        return new self($versions);
    }

    /** Packagist stores the TAG (`v0.3.3`); npm and the index use the bare version. */
    public static function normalize(string $version): string
    {
        return ltrim($version, 'vV');
    }

    public function version(string $name): ?string
    {
        return $this->versions[$name] ?? null;
    }

    public function with(string $name, string $version): self
    {
        $copy = clone $this;
        $copy->versions[$name] = self::normalize($version);

        return $copy;
    }

    public function without(string $name): self
    {
        $copy = clone $this;
        unset($copy->versions[$name]);

        return $copy;
    }
}
