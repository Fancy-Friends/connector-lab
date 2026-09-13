<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\PlanProposals;
use App\Lab\Overseer\Catalogue;
use App\Lab\Overseer\Planner;
use App\Lab\Overseer\Spec;
use App\Models\OverseerBatch;
use App\Models\OverseerProposal;
use FancyFlow\Laravel\Models\Workflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Overseer's review surface.
 *
 * ACCEPTING is what creates a flow, and it happens here — in a request a person
 * made — never inside the Overseer. That split is the whole design: the agent
 * designs, a person agrees, and the agreement is the thing that has an effect.
 */
final class OverseerController extends Controller
{
    public function __construct(private readonly Planner $planner) {}

    public function index(): Response
    {
        return Inertia::render('overseer/Index', [
            // The passes, newest first, read from their ROWS. The gaps a pass
            // reports — asked-for-but-missing, untouched, and REFUSED with the
            // connector's own reason — used to be flashed, which showed them once
            // and lost them on reload. The refusals are the interesting half.
            'batches' => OverseerBatch::query()
                ->withCount('proposals')
                ->latest('id')
                ->limit(10)
                ->get()
                ->map(fn (OverseerBatch $batch): array => [
                    'id' => $batch->id,
                    'key' => $batch->key,
                    'planner' => $batch->planner,
                    'status' => $batch->status,
                    'proposals' => $batch->proposals_count,
                    'uncovered' => $batch->uncovered ?? [],
                    'outsideBrief' => $batch->outside_brief ?? [],
                    'refused' => $batch->refused ?? [],
                    'error' => $batch->error,
                    'specDigest' => substr((string) $batch->spec_digest, 0, 12),
                    'startedAt' => $batch->started_at?->toIso8601String(),
                    'finishedAt' => $batch->finished_at?->toIso8601String(),
                    'at' => $batch->created_at?->toIso8601String(),
                ])
                ->all(),
            // Open proposals first, newest first, then the decided ones — each
            // under its OWN cut. One cut over the ordered union let a proposal
            // somebody had JUST rejected fall off the page: every planning pass
            // adds its proposals and nothing retires the earlier ones, so open
            // proposals outgrow any single cut and everything sorted after them
            // vanishes without trace.
            'proposals' => OverseerProposal::query()
                ->where('status', OverseerProposal::PROPOSED)
                ->latest('id')
                ->limit(200)
                ->get()
                ->concat(
                    OverseerProposal::query()
                        ->where('status', '!=', OverseerProposal::PROPOSED)
                        ->latest('id')
                        ->limit(50)
                        ->get(),
                )
                ->map(fn (OverseerProposal $proposal): array => [
                    'id' => $proposal->id,
                    'title' => $proposal->title,
                    'rationale' => $proposal->rationale,
                    'planner' => $proposal->planner,
                    'covers' => $proposal->covers,
                    'nodes' => count($proposal->graph['graph']['nodes'] ?? []),
                    'specDigest' => substr((string) $proposal->spec_digest, 0, 12),
                    'graphDigest' => substr((string) $proposal->graph_digest, 0, 12),
                    'status' => $proposal->status,
                    'workflowId' => $proposal->workflow_id,
                    'reason' => $proposal->decided_reason,
                    'at' => $proposal->created_at?->toIso8601String(),
                ])
                ->all(),
            // The tools the planner may use, with their costs, rendered rather than
            // documented: what an agent is allowed to know is a thing a reader of
            // this page should be able to check.
            'tools' => Catalogue::tools(),
            'intent' => Spec::coverEverything()->intent,
        ]);
    }

    /**
     * Queue a planning pass. NOTHING is planned in this request.
     *
     * A pass runs 28 fake-mode graphs before it stores anything, and a model-
     * backed planner adds a model turn on top. A hosted PHP site has a handful of
     * workers; one pass in a request holds one for the duration, and every other
     * visitor gets an empty body — which is exactly how Prism's lab went down.
     * So: create the row, dispatch, return. The page reads the row.
     */
    public function plan(): RedirectResponse
    {
        $spec = Spec::coverEverything();

        $batch = OverseerBatch::create([
            'key' => (string) Str::ulid(),
            'planner' => $this->planner->name(),
            'spec' => $spec->toArray(),
            'spec_digest' => $spec->digest(),
        ]);

        PlanProposals::dispatch($batch->id);

        return back()->with('status', 'Planning pass queued. The page refreshes as it runs.');
    }

    /**
     * A brief typed into the companion becomes a queued pass.
     *
     * The intent is the person's words; the kinds are what they `@`-mentioned.
     * A kind this host has not installed is REFUSED here, where they can see it,
     * rather than dropped: a brief that silently came back covering everything
     * reads as the planner ignoring the person. The mode is not theirs to set.
     */
    public function brief(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'brief' => ['required', 'string', 'min:3', 'max:2000'],
            'kinds' => ['nullable', 'array', 'max:50'],
            'kinds.*' => ['string', Rule::in(Catalogue::actionKinds())],
        ], [
            'kinds.*.in' => 'The :attribute is not a connector kind this host can run.',
        ]);

        $spec = Spec::for($validated['brief'], $validated['kinds'] ?? []);

        $batch = OverseerBatch::create([
            'key' => (string) Str::ulid(),
            'planner' => $this->planner->name(),
            'spec' => $spec->toArray(),
            'spec_digest' => $spec->digest(),
        ]);

        PlanProposals::dispatch($batch->id);

        return back()->with('status', 'Brief queued. The Overseer will propose; you decide.');
    }

    public function accept(OverseerProposal $proposal): RedirectResponse
    {
        if ($proposal->isDecided()) {
            return back()->withErrors(['proposal' => 'That proposal has already been decided.']);
        }

        $workflow = Workflow::create([
            'name' => $proposal->title,
            'schema' => $proposal->graph,
            'version' => 1,
        ]);

        $proposal->update([
            'status' => OverseerProposal::ACCEPTED,
            'workflow_id' => $workflow->id,
            'decided_at' => now(),
        ]);

        return to_route('flows.show', $workflow)->with('status', 'Accepted — the flow is yours to run.');
    }

    public function reject(Request $request, OverseerProposal $proposal): RedirectResponse
    {
        // A reason is REQUIRED. A rejection with none cannot be told from a
        // proposal nobody opened, and the next planning pass would propose it
        // again with nothing recorded about why it was not wanted.
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        if ($proposal->isDecided()) {
            return back()->withErrors(['proposal' => 'That proposal has already been decided.']);
        }

        $proposal->update([
            'status' => OverseerProposal::REJECTED,
            'decided_reason' => $validated['reason'],
            'decided_at' => now(),
        ]);

        return back()->with('status', 'Rejected.');
    }
}
