<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Lab\Overseer\Catalogue;
use App\Lab\Overseer\Overseer;
use App\Lab\Overseer\Spec;
use App\Models\OverseerProposal;
use FancyFlow\Laravel\Models\Workflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    public function __construct(private readonly Overseer $overseer) {}

    public function index(): Response
    {
        return Inertia::render('overseer/Index', [
            'proposals' => OverseerProposal::query()
                ->orderByRaw("case status when 'proposed' then 0 else 1 end")
                ->latest('id')
                ->limit(200)
                ->get()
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

    public function plan(): RedirectResponse
    {
        $batch = $this->overseer->propose(Spec::coverEverything());

        $status = sprintf('%d proposal(s) designed by the %s planner.', count($batch->proposals), $batch->planner);
        if ($batch->uncovered !== []) {
            $status .= ' NOT covered: '.implode(', ', $batch->uncovered).'.';
        }

        // The refusals are the interesting half, so they are flashed as their own
        // thing rather than folded into a count. Each is a connector the Overseer
        // could not design a runnable test for, with the connector's own words —
        // which is a finding about that connector's config surface.
        return back()
            ->with('status', $status)
            ->with('refused', array_map(static fn (array $entry): array => [
                'title' => $entry['title'],
                'why' => $entry['why'],
            ], $batch->refused));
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
