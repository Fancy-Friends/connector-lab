<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

use App\Lab\Lanes\LaneRegistry;
use App\Models\OverseerBatch;

/**
 * The default planner: one runnable workflow per connector action.
 *
 * Deterministic, and needs no model. That is not a placeholder for a cleverer
 * one — it is the shape the job actually has. "Exercise every installed
 * connector on every lane" is a question with a correct answer that can be
 * derived from the index, and deriving it means the same brief produces the same
 * proposals, which is what makes a diff between two batches readable.
 *
 * An LLM-backed planner is worth having for the questions this cannot answer —
 * a multi-step flow across two providers, a graph shaped to reproduce a reported
 * failure — and it implements the same interface under the same guards.
 *
 * Every graph is `manual_trigger → <connector> → output`:
 *
 *  - the TRIGGER is manual because a person presses Run, and because naming it as
 *    the live entry point is what keeps the other branches of a multi-trigger
 *    graph from running;
 *  - the OUTPUT node is what makes the result readable — a run whose terminal
 *    value is only inside a connector node's port envelope is a run somebody has
 *    to decode;
 *  - `mode: fake` comes from the Spec and is re-checked by the Overseer, because
 *    a test that can reach a real provider is not a test.
 */
final class CoveragePlanner implements Planner
{
    public function __construct(
        private readonly KindSchemas $schemas,
        private readonly LaneRegistry $lanes,
    ) {}

    public function name(): string
    {
        return 'coverage';
    }

    public function plan(Spec $spec, OverseerBatch $batch): array
    {
        $proposals = [];

        foreach ($spec->resolvedKinds() as $kind) {
            $described = Catalogue::describeKind($kind);

            if ($described === null) {
                continue;
            }

            [$config, $added] = $this->sufficientConfigFor($kind, $spec);

            $proposals[] = new Proposal(
                title: $described['serviceTitle'].' — '.$described['title'].' (fake)',
                rationale: $this->rationaleFor($described, $spec, $added),
                graph: $this->graphFor($kind, $described, $config),
                covers: [$kind],
            );
        }

        return $proposals;
    }

    /**
     * A config the connector actually ACCEPTS, and which optional fields it took.
     *
     * The required fields are a starting point, not an answer: a connector's real
     * requirement is not always expressible in its config schema. Amazon SES needs
     * a `text` OR an `html` body — the kit's `requireOneOf` — and neither can be
     * marked `required`, so a config built from `required` alone is refused with
     * both fields legitimately unset.
     *
     * So the CONNECTOR is the oracle: fill what the schema demands, run it in fake
     * mode, and add one optional field at a time until it is accepted. Bounded by
     * the field list, deterministic in schema order, and reaching no network.
     *
     * What it had to ADD is returned, because that is a finding rather than
     * bookkeeping: a field the connector requires and the schema does not declare
     * is a gap between what a node says it needs and what it needs, and the editor
     * renders the schema. A person filling that form has no way to know.
     *
     * @return array{0: array<string,mixed>, 1: list<string>}
     */
    private function sufficientConfigFor(string $kind, Spec $spec): array
    {
        $config = $this->schemas->fakeConfigFor($kind) + ['mode' => $spec->mode];
        $lane = $this->lanes->get('php');
        $added = [];

        if ($lane->run($this->graphWith($kind, $config))->ok) {
            return [$config, $added];
        }

        foreach ($this->schemas->optionalFieldsFor($kind) as $field) {
            $config[$field['key']] = KindSchemas::fill($field);
            $added[] = (string) $field['key'];

            if ($lane->run($this->graphWith($kind, $config))->ok) {
                return [$config, $added];
            }
        }

        // Exhausted. Return it anyway — the Overseer's guard refuses the proposal
        // and names the connector's own error, which is more useful than a planner
        // silently dropping a connector from coverage.
        return [$config, $added];
    }

    /** @param array<string,mixed> $config */
    private function graphWith(string $kind, array $config): array
    {
        return $this->graphFor($kind, ['serviceTitle' => 'probe', 'title' => 'probe'], $config);
    }

    /**
     * Why this workflow is worth running — written for the reviewer, not the log.
     *
     * It says what the run would PROVE and what it would not, because a connector
     * exercised in fake mode proves the request is built and the response is
     * parsed, and proves nothing whatever about the provider still accepting it.
     * A proposal that left that out would be read as stronger than it is.
     */
    private function rationaleFor(array $described, Spec $spec, array $added = []): string
    {
        $proves = "Proves {$described['serviceTitle']}'s `{$described['kind']}` node builds its request, "
            .'runs on every lane, and parses a response into the shape its `outputShape` declares. '
            .'Runs identically on the PHP, Node and Python engines, so a runtime that drifted is visible.';

        $doesNot = ' Does NOT prove '.$described['serviceTitle'].' still accepts that request: fake mode '
            .'never reaches the network. A workflow completing is not a connector working.';

        $estate = match (true) {
            ($described['sandbox'] ?? null) === null => '',
            $described['sandboxSelectable'] === false => ' There is no selectable test estate for this provider ('
                .$described['sandbox'].'), so fake mode is the only safe way to exercise it at all.',
            default => ' A sandbox estate exists ('.$described['sandbox'].'), so a person can re-point this flow '
                .'at it once the fake run is clean.',
        };

        $replay = ($described['sideEffects'] ?? null) === 'unsafe-to-replay'
            ? ' The node is marked unsafe-to-replay, which is why the mode matters more here than elsewhere: '
                .'a real run that retried would repeat the effect rather than recover from it.'
            : '';

        // A gap worth a reviewer's attention rather than a footnote: the connector
        // refused a config that satisfied every field its schema marks required, so
        // the editor renders a form a person can fill completely and still be
        // rejected by.
        $gap = $added === [] ? '' : ' NOTE: the connector refused a config carrying every field its schema marks '
            .'required, and accepted one only after '.implode(', ', array_map(
                static fn (string $key): string => "`{$key}`",
                $added,
            )).' was added. Its real requirement is not expressible in the schema the editor renders — '
            .'`requireOneOf` is the usual cause — so a person filling that form has no way to know.';

        return $proves.$doesNot.$estate.$replay.$gap;
    }

    /**
     * @param  array<string,mixed>  $config
     * @return array<string,mixed>
     */
    private function graphFor(string $kind, array $described, array $config): array
    {
        return [
            // Both engines that are not PHP refuse a document without it.
            'version' => 1,
            'name' => $described['serviceTitle'].' — '.$described['title'].' (fake)',
            'graph' => [
                'nodes' => [
                    [
                        'id' => 'start',
                        'kind' => '@particle-academy/manual_trigger',
                        'label' => 'Run it',
                        'config' => [],
                        'position' => ['x' => 0, 'y' => 0],
                    ],
                    [
                        'id' => 'subject',
                        'kind' => $kind,
                        'label' => $described['title'],
                        // A config the connector has ACCEPTED, not one that merely
                        // satisfies the schema. A config carrying only `mode: fake`
                        // imports cleanly and dies on the provider's own validation —
                        // which is how 25 unrunnable proposals once passed every
                        // check here.
                        'config' => $config,
                        'position' => ['x' => 280, 'y' => 0],
                    ],
                    [
                        'id' => 'out',
                        'kind' => '@particle-academy/output',
                        'label' => 'Result',
                        'config' => [],
                        'position' => ['x' => 560, 'y' => 0],
                    ],
                ],
                'edges' => [
                    ['id' => 'start-subject', 'source' => 'start', 'target' => 'subject', 'sourceHandle' => 'out', 'targetHandle' => 'in'],
                    ['id' => 'subject-out', 'source' => 'subject', 'target' => 'out', 'sourceHandle' => 'out', 'targetHandle' => 'in'],
                ],
            ],
        ];
    }
}
