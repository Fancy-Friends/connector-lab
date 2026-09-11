<?php

declare(strict_types=1);

namespace App\Lab;

/**
 * No workflow may name a secret (decision D1).
 *
 * This repo is PRIVATE on GitHub's Free plan, where an organisation secret
 * arrives as an empty string. A step that read one would not fail; it would
 * run with nothing and go green. Fake mode needs no credential, so nothing in
 * the lab's CI has a reason to name one.
 */
final class SecretFreeCi
{
    /** `${{ secrets.X }}`, and `secrets: inherit` handing them to a called workflow. */
    private const PATTERNS = [
        '/\$\{\{[^}]*\bsecrets\.([A-Za-z0-9_]+)/',
        '/^\s*secrets:\s*(inherit)\b/',
    ];

    /** @return list<string> */
    public static function workflows(string $root): array
    {
        $dir = "{$root}/.github/workflows";
        if (! is_dir($dir)) {
            return [];
        }

        $files = [...(glob("{$dir}/*.yml") ?: []), ...(glob("{$dir}/*.yaml") ?: [])];
        sort($files);

        return $files;
    }

    /**
     * @param  list<string>  $files
     * @return list<string> `file:line names secrets.X`
     */
    public static function violations(array $files): array
    {
        $violations = [];

        foreach ($files as $file) {
            foreach (file($file) ?: [] as $n => $line) {
                foreach (self::PATTERNS as $pattern) {
                    if (preg_match($pattern, $line, $m)) {
                        $violations[] = basename($file).':'.($n + 1).' names secrets.'.$m[1];
                    }
                }
            }
        }

        return $violations;
    }
}
