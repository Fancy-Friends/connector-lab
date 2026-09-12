<?php

declare(strict_types=1);

namespace App\Lab\Parity;

use RuntimeException;

/**
 * The graphs every lane runs, read off disk.
 *
 * `resources/parity/flows/*.json` are real WorkflowSchema documents — the editor
 * loads them, the engines import them, and nothing in between rewrites them.
 * `resources/parity/goldens/<name>.json` is the authored expectation for each.
 *
 * Both directions of the pairing are reportable: a graph with no golden agrees
 * with nothing, and a golden naming no graph is an expectation about a file
 * somebody deleted.
 */
final class ParitySuite
{
    /** @param array<string,ParityGraph> $graphs */
    private function __construct(
        private readonly array $graphs,
        private readonly array $orphanGoldens,
    ) {}

    public static function load(?string $root = null): self
    {
        $root ??= resource_path('parity');
        $graphs = [];

        foreach (glob($root.'/flows/*.json') ?: [] as $path) {
            $name = basename($path, '.json');
            $schema = self::read($path);
            $goldenPath = $root.'/goldens/'.$name.'.json';
            $graphs[$name] = new ParityGraph(
                name: $name,
                title: (string) ($schema['name'] ?? $name),
                schema: $schema,
                golden: is_file($goldenPath) ? Golden::fromArray(self::read($goldenPath)) : null,
                path: $path,
            );
        }

        $orphans = [];
        foreach (glob($root.'/goldens/*.json') ?: [] as $path) {
            $name = basename($path, '.json');
            if (! isset($graphs[$name])) {
                $orphans[] = $name;
            }
        }

        ksort($graphs);

        return new self($graphs, $orphans);
    }

    /** @return array<string,ParityGraph> */
    public function graphs(): array
    {
        return $this->graphs;
    }

    public function graph(string $name): ParityGraph
    {
        return $this->graphs[$name] ?? throw new RuntimeException("no parity graph named {$name}");
    }

    /** @return list<string> */
    public function goldensWithoutGraph(): array
    {
        return $this->orphanGoldens;
    }

    /** @return array<string,mixed> */
    private static function read(string $path): array
    {
        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw new RuntimeException("{$path} is not readable JSON: ".json_last_error_msg());
        }

        return $decoded;
    }
}
