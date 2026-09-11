<?php

declare(strict_types=1);

namespace App\Lab;

/**
 * Does any dependency resolve from the local disk instead of a registry?
 *
 * The lab installs what SHIPPED. A path repository into a connector checkout,
 * or a `file:` dependency, runs source nobody else can install — and hides the
 * one class of defect a published install exists to find.
 */
final class Provenance
{
    /** A dependency spec that points at the disk rather than a registry. */
    private const LOCAL_SPEC = '/^(file:|link:|portal:|workspace:|\.{1,2}[\/\\\\]|\/|[A-Za-z]:[\/\\\\])/';

    /** @return list<string> one sentence per local dependency, naming it */
    public static function localDependencies(string $root): array
    {
        $problems = [];

        $composer = self::json("{$root}/composer.json");
        foreach (array_values($composer['repositories'] ?? []) as $i => $repository) {
            $type = (string) ($repository['type'] ?? '?');
            $url = (string) ($repository['url'] ?? '');
            if (in_array($type, ['path', 'artifact'], true) || preg_match(self::LOCAL_SPEC, $url)) {
                $problems[] = "composer.json: repository #{$i} is a {$type} repository at {$url} — install the published package instead";
            }
        }

        $composerLock = self::json("{$root}/composer.lock");
        foreach ([...($composerLock['packages'] ?? []), ...($composerLock['packages-dev'] ?? [])] as $package) {
            if (($package['dist']['type'] ?? null) === 'path') {
                $problems[] = "composer.lock: {$package['name']} was installed from a local path";
            }
        }

        $package = self::json("{$root}/package.json");
        foreach (['dependencies', 'devDependencies', 'optionalDependencies', 'peerDependencies'] as $section) {
            foreach ($package[$section] ?? [] as $name => $spec) {
                if (is_string($spec) && preg_match(self::LOCAL_SPEC, $spec)) {
                    $problems[] = "package.json: {$name} resolves from the local disk ({$spec})";
                }
            }
        }

        $npmLock = self::json("{$root}/package-lock.json");
        foreach ($npmLock['packages'] ?? [] as $path => $entry) {
            if ($path === '') {
                continue;
            }
            if (! empty($entry['link']) || str_starts_with((string) ($entry['resolved'] ?? ''), 'file:')) {
                $problems[] = "package-lock.json: {$path} is linked from the local disk";
            }
        }

        return $problems;
    }

    /** @return array<string,mixed> */
    private static function json(string $path): array
    {
        return is_file($path) ? (array) json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }
}
