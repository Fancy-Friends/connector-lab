<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

use App\Lab\Lanes\LaneRegistry;
use App\Models\LaneRun;
use App\Models\OverseerProposal;
use FancyFlow\Laravel\FancyFlowManager;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The Overseer: it designs test workflows, and it stops.
 *
 * Every guard lives HERE rather than in a planner, so it applies to whatever
 * planner is bound — a deterministic one today, a model-backed one later. A
 * planner cannot loosen a guard by being written differently, which is the only
 * arrangement that survives replacing the planner with something that can argue.
 *
 * The guards, and what each prevents:
 *
 *  - **PROPOSE-ONLY.** This class has no route to `Workflow::create()` or
 *    `FancyFlow::dispatch()`. An agent that designs a test and also enacts it has
 *    no reviewable step, and in a lab whose output is a verdict about somebody
 *    else's API, the reviewable step is the product.
 *  - **FAKE MODE, re-checked.** A proposal whose connector node is not in fake
 *    mode is REFUSED, not corrected. Correcting it would make a planner that
 *    proposes live runs indistinguishable from one that does not.
 *  - **STRICT IMPORT.** A graph that cannot import is refused here, where the
 *    fault is the Overseer's, rather than surfacing as a reviewer's problem.
 *  - **THE SPEC IS FROZEN.** Each proposal records the digest of the exact brief
 *    it answered.
 */
final class Overseer
{
    public function __construct(
        private readonly Planner $planner,
        private readonly FancyFlowManager $flow,
        private readonly LaneRegistry $lanes,
    ) {}

    public function propose(Spec $spec): Batch
    {
        $batch = (string) Str::ulid();
        $asked = $spec->resolvedKinds();
        $stored = [];
        $covered = [];

        $refused = [];

        foreach ($this->planner->plan($spec) as $proposal) {
            // REFUSED, and the batch carries on.
            //
            // Throwing aborted the whole pass on the first stubborn connector, so
            // one provider whose semantics a synthetic config cannot satisfy —
            // Square wants `amount` as a positive integer in the smallest currency
            // unit — cost coverage of the other twenty-seven. Worse, the failure
            // arrived as an exception from a planning run, which reads as the
            // Overseer being broken rather than as a finding about a connector.
            if (($why = $this->unsafeBecause($proposal)) !== null) {
                $refused[] = ['title' => $proposal->title, 'covers' => $proposal->covers, 'why' => $why];

                continue;
            }

            $stored[] = OverseerProposal::create([
                'batch' => $batch,
                'planner' => $this->planner->name(),
                'spec' => $spec->toArray(),
                'spec_digest' => $spec->digest(),
                'title' => $proposal->title,
                'rationale' => $proposal->rationale,
                'graph' => $proposal->graph,
                'graph_digest' => LaneRun::digestOf($proposal->graph),
                'covers' => $proposal->covers,
            ]);

            $covered = [...$covered, ...$proposal->covers];
        }

        return new Batch(
            batch: $batch,
            planner: $this->planner->name(),
            specDigest: $spec->digest(),
            proposals: $stored,
            // What the brief ASKED for and nothing proposed covers — the planner
            // failing at the job it was given.
            uncovered: array_values(array_diff($asked, $covered)),
            // What this batch does not touch AT ALL. Scope, not a fault, and the
            // field that stops a narrow brief reading as full coverage: a
            // one-connector brief has an empty `uncovered` and is not coverage.
            outsideBrief: array_values(array_diff(Catalogue::actionKinds(), $covered)),
            refused: $refused,
        );
    }

    /**
     * Why this proposal must not be stored, or null when it is fine.
     *
     * Refused rather than repaired. Repairing would hide the planner that produced
     * it, and the whole reason the guards sit out here is so that a planner which
     * starts proposing live runs is LOUD rather than quietly corrected on the way
     * past.
     *
     * A LIVE MODE is a fault in the planner. An unrunnable graph is usually a
     * finding about the CONNECTOR, and both are reported the same way — the
     * difference is legible in the message, and neither is allowed to become a
     * stored proposal.
     */
    private function unsafeBecause(Proposal $proposal): ?string
    {
        foreach ((array) ($proposal->graph['graph']['nodes'] ?? []) as $node) {
            if (! Catalogue::isConnectorKind((string) ($node['kind'] ?? ''))) {
                continue;
            }

            $mode = $node['config']['mode'] ?? null;
            if ($mode !== 'fake') {
                // This one really is a bug in the planner, and it must never be
                // survivable: a proposal that could reach a real provider is the one
                // failure a review step cannot be trusted to catch, because it looks
                // exactly like every other proposal.
                throw new RuntimeException(sprintf(
                    '%s proposed `%s` in mode %s. The Overseer only designs fake-mode tests; a real estate is '
                    .'chosen by a person on a flow, never by a proposal.',
                    $this->planner->name(),
                    $node['kind'] ?? '(unnamed)',
                    json_encode($mode),
                ));
            }
        }

        $imported = $this->flow->import($proposal->graph, lenient: false);

        if (! $imported->ok) {
            return 'it does not import: '.implode('; ', array_map(
                static fn ($issue): string => $issue->message,
                $imported->errors(),
            ));
        }

        // And it must RUN.
        //
        // Importing is not running, and the gap between them is where the first
        // version of this Overseer lived: 25 graphs carrying only `mode: fake`
        // imported cleanly, and the first one anybody pressed Run on died on
        // `playlist_item_insert: "playlistId" is required`. Twenty-five proposals
        // that passed every check here and none of which worked.
        //
        // Cheap to check and only checkable here — a connector's required config is
        // validated by the connector, not by the schema, so nothing static sees it.
        // In fake mode this reaches no network.
        $outcome = $this->lanes->get('php')->run($proposal->graph);

        return $outcome->ok ? null : 'it imports and does not run: '.($outcome->error ?? 'no reason given');
    }
}
