<?php

declare(strict_types=1);

namespace App\Lab;

/**
 * Weaver's rigging docs — how the connectors are kept current, secure and
 * correct — as exported into the lab by `npm run lab:docs` in weaver.agi.
 *
 * An EXPORT rather than a read across repos (D3): weaver.agi is private and the
 * lab's CI can read nothing but the lab. The export writes index.json with the
 * weaver commit it came from, so a stale copy says how stale it is.
 *
 * Only names the index lists are served. A request names a document, never a
 * path, so nothing outside this directory can be reached through it.
 */
final class RiggingDocs
{
    public static function directory(): string
    {
        return resource_path('docs/rigging');
    }

    /** @return array{source: string, commit: ?string, exportedAt: ?string, documents: list<array{name: string, title: string, from: string}>} */
    public static function index(): array
    {
        $file = self::directory().'/index.json';
        if (! is_file($file)) {
            return ['source' => 'weaver.agi', 'commit' => null, 'exportedAt' => null, 'documents' => []];
        }

        return json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array{name: string, title: string, from: string}|null */
    public static function find(string $name): ?array
    {
        foreach (self::index()['documents'] as $document) {
            if ($document['name'] === $name) {
                return $document;
            }
        }

        return null;
    }

    public static function markdown(string $name): string
    {
        return (string) file_get_contents(self::directory()."/{$name}.md");
    }
}
