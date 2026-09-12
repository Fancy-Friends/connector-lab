<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

use App\Models\OverseerBatch;
use Prism\Harness\PrismHarness;
use RuntimeException;

/**
 * The model-backed planner, on the Prism harness.
 *
 * It answers the questions the deterministic planner cannot — a multi-step
 * flow across two providers, a graph shaped to reproduce a reported failure —
 * and it is bound through the same seam under the same guards. Nothing here
 * decides whether a proposal is safe; {@see Overseer} does, after, and a model
 * cannot argue with a check it never sees.
 *
 * Three decisions, each Prism's advice made concrete:
 *
 *  - **One session per BATCH.** The participant is the batch row and the scope
 *    is its key, so a pass never replays an earlier pass into its context. A
 *    neighbouring lab scoped by scenario reached 3,580 messages on one thread
 *    and watched its verdicts drift.
 *  - **The mode is `plan`,** whose tool list is only the `describe_*` tools —
 *    nothing that creates. The harness treats that list as a ceiling.
 *  - **Provider and model come from the harness's own config** (`HARNESS_PROVIDER`,
 *    `HARNESS_MODEL`); the key is Prism's standard `ANTHROPIC_API_KEY`. This
 *    class names none of them.
 *
 * The reply is JSON, and a reply that is not is REFUSED rather than read as
 * "nothing proposed": an empty list would settle the batch as done, which reads
 * as a considered answer. Text-then-parse is the only shape the harness offers
 * today — it has no structured path; Prism has recorded that as a gap with this
 * planner as the named consumer — and the refusal stays even if a schema
 * arrives, because a valid-but-empty document is the same false negative.
 *
 * Two bounds, and which layer holds each (from Prism, out of the source):
 *
 *  - WITHIN a turn the bound is the mode's `max_steps`, not compaction. Each
 *    step appends a tool call and its result to what the model sees and nothing
 *    trims it, so the `describe_*` payloads are kept small on purpose —
 *    `describe_connectors` is a summary, and detail is per kind on request.
 *  - BETWEEN turns compaction is moot: one `send()` on a fresh scope has nothing
 *    stored to compact, so `HARNESS_KEEP_RECENT` is deliberately unset. The scope
 *    persists, though, so a second `send()` on the same batch key would inherit
 *    the unbounded default. What prevents that today is the Overseer refusing to
 *    re-plan a settled row — a guard in OUR job, not the harness. If a pass ever
 *    becomes multi-turn, set `keep_recent` and bind an `EvictionSink` in the same
 *    commit.
 */
final class PrismPlanner implements Planner
{
    public const MODE = 'plan';

    public function __construct(private readonly PrismHarness $harness) {}

    public function name(): string
    {
        return 'prism';
    }

    public function plan(Spec $spec, OverseerBatch $batch): array
    {
        $response = $this->harness
            ->for($batch)
            ->session("overseer:{$batch->key}")
            ->usingMode(self::MODE)
            ->send($this->brief($spec));

        return $this->parse($response->text());
    }

    /**
     * The brief, in words a model can act on.
     *
     * The system prompt (in the mode's config) carries the standing rules; this
     * carries the ask — which kinds, which mode, and the exact document shape,
     * because a shape described loosely is a shape guessed at.
     */
    private function brief(Spec $spec): string
    {
        $kinds = implode("\n", array_map(static fn (string $k): string => "- {$k}", $spec->resolvedKinds()));

        return <<<BRIEF
        {$spec->intent}

        Design one runnable test workflow per connector kind below. Every connector node MUST carry `"mode": "{$spec->mode}"` in its config, and every field that `describe_kind` marks `required` must be filled with a plausible value. Use the `describe_*` tools to look — they are free and read-only.

        Kinds to cover:
        {$kinds}

        Answer with ONE JSON document and nothing else:

        {"proposals": [
          {
            "title": "Provider — what it exercises (fake)",
            "rationale": "What a run PROVES and what it does NOT. A workflow completing is not a connector working.",
            "covers": ["@particle-academy/<kind>"],
            "graph": {
              "version": 1,
              "name": "same as title",
              "graph": {
                "nodes": [
                  {"id": "start", "kind": "@particle-academy/manual_trigger", "label": "Run it", "config": {}, "position": {"x": 0, "y": 0}},
                  {"id": "subject", "kind": "@particle-academy/<kind>", "label": "...", "config": {"mode": "{$spec->mode}", "...": "..."}, "position": {"x": 280, "y": 0}},
                  {"id": "out", "kind": "@particle-academy/output", "label": "Result", "config": {}, "position": {"x": 560, "y": 0}}
                ],
                "edges": [
                  {"id": "e1", "source": "start", "target": "subject", "sourceHandle": "out", "targetHandle": "in"},
                  {"id": "e2", "source": "subject", "target": "out", "sourceHandle": "out", "targetHandle": "in"}
                ]
              }
            }
          }
        ]}
        BRIEF;
    }

    /**
     * The reply as proposals, or a RuntimeException that says why not.
     *
     * Tolerant of a ``` fence — models fence JSON more often than not — and of
     * nothing else. A `covers` the model left out is derived from the connector
     * kinds in the graph, because that is a fact about the graph rather than an
     * opinion; a missing title, rationale or graph is not derivable and is refused.
     *
     * @return list<Proposal>
     */
    public function parse(string $text): array
    {
        $body = trim($text);
        if (preg_match('/```(?:json)?\s*(.*?)```/s', $body, $m) === 1) {
            $body = trim($m[1]);
        }

        $decoded = json_decode($body, true);
        $proposals = is_array($decoded) ? ($decoded['proposals'] ?? null) : null;

        if (! is_array($proposals) || ! array_is_list($proposals)) {
            throw new RuntimeException(
                'the model did not answer with the proposals JSON — it said: '.mb_substr(trim($text), 0, 200),
            );
        }

        $out = [];
        foreach ($proposals as $i => $raw) {
            $title = $raw['title'] ?? null;
            $rationale = $raw['rationale'] ?? null;
            $graph = $raw['graph'] ?? null;

            if (! is_string($title) || ! is_string($rationale) || ! is_array($graph) || ! isset($graph['graph']['nodes'])) {
                throw new RuntimeException("proposal {$i} is missing a title, a rationale or a graph with nodes");
            }

            $covers = array_values(array_filter((array) ($raw['covers'] ?? []), 'is_string'));
            if ($covers === []) {
                foreach ((array) $graph['graph']['nodes'] as $node) {
                    $kind = (string) ($node['kind'] ?? '');
                    if ($kind !== '' && Catalogue::isConnectorKind($kind)) {
                        $covers[] = $kind;
                    }
                }
            }

            $out[] = new Proposal(title: $title, rationale: $rationale, graph: $graph, covers: array_values(array_unique($covers)));
        }

        return $out;
    }
}
