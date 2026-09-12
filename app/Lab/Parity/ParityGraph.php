<?php

declare(strict_types=1);

namespace App\Lab\Parity;

/**
 * One graph every lane runs, and the authored expectation it must satisfy.
 *
 * The schema is handed to each engine UNCHANGED. A lane that needed the graph
 * translated first would be testing the translator.
 */
final class ParityGraph
{
    /** @param array<string,mixed> $schema */
    public function __construct(
        public readonly string $name,
        public readonly string $title,
        public readonly array $schema,
        public readonly ?Golden $golden,
        public readonly string $path,
    ) {}

    /** The kinds this graph uses — what a lane must have installed to run it. */
    public function kinds(): array
    {
        $kinds = [];
        foreach ((array) ($this->schema['graph']['nodes'] ?? []) as $node) {
            $kind = (string) ($node['kind'] ?? '');
            if ($kind !== '' && ! in_array($kind, $kinds, true)) {
                $kinds[] = $kind;
            }
        }

        return $kinds;
    }

    /** The connector kinds only — the engine's own builtins are on every lane. */
    public function connectorKinds(): array
    {
        return array_values(array_filter(
            $this->kinds(),
            static fn (string $kind): bool => ! in_array(str_replace('@particle-academy/', '', $kind), [
                'manual_trigger', 'webhook_trigger', 'schedule_trigger', 'branch', 'for_each',
                'merge', 'subflow', 'switch_case', 'transform', 'wait', 'log', 'output', 'webhook_out',
                'note', 'subgraph',
            ], true),
        ));
    }
}
