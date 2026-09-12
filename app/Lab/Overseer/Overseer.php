<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

use App\Jobs\PlanProposals;
use App\Lab\Lanes\LaneRegistry;
use App\Models\LaneRun;
use App\Models\OverseerBatch;
use App\Models\OverseerProposal;
use FancyFlow\Laravel\FancyFlowManager;
use Illuminate\Support\Str;
use Prism\Harness\Exceptions\SessionLocked;
use RuntimeException;
use Throwable;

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

    /**
     * Create a batch row and plan it NOW, in this process.
     *
     * For tests and for callers that already are on a worker. A request must not
     * call this — it creates the row and dispatches {@see PlanProposals}
     * instead, because a pass runs 28 fake-mode graphs before it stores anything
     * and a hosted PHP site has a handful of workers to hold.
     */
    public function propose(Spec $spec): Batch
    {
        $batch = OverseerBatch::create([
            'key' => (string) Str::ulid(),
            'planner' => $this->planner->name(),
            'spec' => $spec->toArray(),
            'spec_digest' => $spec->digest(),
        ]);

        $this->plan($batch);

        return $this->batchOf($batch->fresh());
    }

    /**
     * Run one planning pass and settle its row.
     *
     * Idempotent on a settled row: a redelivered job must not re-plan a batch that
     * already has proposals, because the second pass would double every one of
     * them. A pass that throws is recorded as FAILED with the planner's own error —
     * a pass that died is a different fact from one that found nothing, and the
     * queue's exit code is not where anybody looks.
     */
    public function plan(OverseerBatch $batch): void
    {
        if ($batch->isSettled()) {
            return;
        }

        // A pass OWNS its rows. A worker killed mid-pass leaves the row RUNNING
        // with the proposals it had stored so far; once the harness's lock TTL
        // expires a redelivery re-plans it — the right recovery — and without
        // this it would APPEND a second full set to the half that survived.
        // Prism's point, verified: the idempotence guard is ours, not the lock's.
        OverseerProposal::query()->where('batch', $batch->key)->delete();

        $spec = Spec::fromArray($batch->spec);
        $batch->update([
            'status' => OverseerBatch::RUNNING,
            // The planner that actually RAN, which may differ from the one bound
            // when the row was created.
            'planner' => $this->planner->name(),
            'started_at' => now(),
        ]);

        $asked = $spec->resolvedKinds();
        $covered = [];
        $refused = [];

        try {
            foreach ($this->planner->plan($spec, $batch) as $proposal) {
                // REFUSED, and the batch carries on.
                //
                // Throwing aborted the whole pass on the first stubborn connector,
                // so one provider whose semantics a synthetic config cannot
                // satisfy — Square wants `amount` as a positive integer in the
                // smallest currency unit — cost coverage of the other
                // twenty-seven. Worse, the failure arrived as an exception from a
                // planning run, which reads as the Overseer being broken rather
                // than as a finding about a connector.
                if (($why = $this->unsafeBecause($proposal)) !== null) {
                    $refused[] = ['title' => $proposal->title, 'covers' => $proposal->covers, 'why' => $why];

                    continue;
                }

                OverseerProposal::create([
                    'batch' => $batch->key,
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
        } catch (SessionLocked) {
            // Someone else has the turn. The harness throws this at once
            // (`lock_wait: 0`) when a redelivered job finds another worker
            // mid-turn on the same batch; that worker will settle the row, and
            // marking it FAILED here would clobber a `done` that is minutes away.
            // A contended pass and a dead pass deserve different words.
            return;
        } catch (Throwable $e) {
            $batch->update([
                'status' => OverseerBatch::FAILED,
                'error' => $e->getMessage(),
                'finished_at' => now(),
            ]);

            return;
        }

        $batch->update([
            'status' => OverseerBatch::DONE,
            // What the brief ASKED for and nothing proposed covers — the planner
            // failing at the job it was given.
            'uncovered' => array_values(array_diff($asked, $covered)),
            // What this batch does not touch AT ALL. Scope, not a fault, and the
            // field that stops a narrow brief reading as full coverage: a
            // one-connector brief has an empty `uncovered` and is not coverage.
            'outside_brief' => array_values(array_diff(Catalogue::actionKinds(), $covered)),
            'refused' => $refused,
            'finished_at' => now(),
        ]);
    }

    /** The row, as the value object the callers of {@see propose()} read. */
    private function batchOf(OverseerBatch $batch): Batch
    {
        return new Batch(
            batch: $batch->key,
            planner: $batch->planner,
            specDigest: $batch->spec_digest,
            proposals: $batch->proposals()->orderBy('id')->get()->all(),
            uncovered: $batch->uncovered ?? [],
            outsideBrief: $batch->outside_brief ?? [],
            refused: $batch->refused ?? [],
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
