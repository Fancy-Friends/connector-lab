<?php

declare(strict_types=1);

namespace App\Lab\Parity;

use ParticleAcademy\Conformance\Conformance;
use RuntimeException;

/**
 * The graphs every lane runs — the estate's `flow/connector-runs` conformance
 * suite, read through its own loader.
 *
 * The lab used to hold these under `resources/parity/`, one WorkflowSchema and
 * one golden per graph. The case was authored here and LANDED in
 * `fancy-conformance` (0.21.0, red first), and from then on a local copy is a
 * second golden that agrees with the table right up until somebody edits one
 * of them. So there is no local copy: each case's `input.schema` is the graph,
 * its `expected.paths` is the golden, and the package's loader — never a
 * transcription of its rows — is what reads them. That loader refuses a table
 * with a duplicate id or an unexplained skip at LOAD time, which is more than
 * the lab's own reader ever did.
 */
final class ParitySuite
{
    /**
     * The pinned fixture-collection version. "We are on an old fixture set" must
     * be visible in a test's output, not inferred from a lockfile; the suite
     * prints the installed version and refuses one that is not this.
     */
    public const CONFORMANCE_VERSION = '0.21.2';

    public const SUITE = 'flow/connector-runs';

    /** @param array<string,ParityGraph> $graphs */
    private function __construct(private readonly array $graphs) {}

    public static function load(): self
    {
        $manifest = Conformance::manifest(self::SUITE);
        $path = Conformance::root().'/suites/'.self::SUITE.'/'.(string) ($manifest['cases'] ?? 'cases.json');
        $source = 'fancy-conformance '.Conformance::version().' · '.self::SUITE;
        $provenance = trim((string) ($manifest['contract']['referenceNote'] ?? ''));

        $graphs = [];
        foreach (Conformance::cases(self::SUITE) as $case) {
            $id = (string) $case['id'];
            $schema = (array) ($case['input']['schema'] ?? []);
            $paths = (array) ($case['expected']['paths'] ?? []);

            // `why` is the argument for the golden's trustworthiness: the suite's
            // provenance note, then whatever the case itself adds.
            $why = trim(implode("\n\n", array_filter([
                $provenance,
                ...array_map(strval(...), (array) ($case['notes'] ?? [])),
            ])));

            $graphs[$id] = new ParityGraph(
                name: $id,
                title: (string) ($schema['name'] ?? $case['title'] ?? $id),
                schema: $schema,
                golden: new Golden(
                    flow: $id,
                    why: $why,
                    equals: (array) ($paths['equals'] ?? []),
                    matches: (array) ($paths['matches'] ?? []),
                    deterministic: array_values((array) ($paths['deterministic'] ?? [])),
                    source: $source,
                ),
                path: $path,
            );
        }

        ksort($graphs);

        return new self($graphs);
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
}
