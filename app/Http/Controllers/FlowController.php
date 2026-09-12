<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Lab\ConnectorIndex;
use App\Lab\Parity\ParitySuite;
use App\Models\LaneRun;
use FancyFlow\Laravel\FancyFlowManager;
use FancyFlow\Laravel\Models\Workflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Flows — the automations, stored in the ENGINE's own workflow table.
 *
 * No lab-owned flow store. `fancy_flow_workflows` already holds a versioned
 * WorkflowSchema and is what `FancyFlow::dispatch()` runs, so a second table
 * here would be two copies of one fact AND would mean the lab was dogfooding
 * its own persistence instead of the engine's.
 */
final class FlowController extends Controller
{
    public function __construct(private readonly FancyFlowManager $flow) {}

    public function index(): Response
    {
        return Inertia::render('flows/Index', [
            'flows' => Workflow::query()
                ->withCount('runs')
                ->latest('id')
                ->get()
                ->map(fn (Workflow $flow): array => [
                    'id' => $flow->id,
                    'name' => $flow->name ?: "Flow {$flow->id}",
                    'version' => $flow->version,
                    'nodes' => count($flow->schema['graph']['nodes'] ?? []),
                    'runs' => $flow->runs_count,
                    'updatedAt' => $flow->updated_at?->toIso8601String(),
                ])
                ->all(),
            // The graphs the lanes compare, offered as starting points: the flow a
            // person opens is then the same document the parity suite runs.
            'templates' => collect(ParitySuite::load()->graphs())
                ->map(fn ($graph): array => [
                    'name' => $graph->name,
                    'title' => $graph->title,
                    'kinds' => $graph->connectorKinds(),
                ])
                ->values()
                ->all(),
        ]);
    }

    public function show(Workflow $workflow): Response
    {
        return Inertia::render('flows/Show', [
            'flow' => [
                'id' => $workflow->id,
                'name' => $workflow->name ?: "Flow {$workflow->id}",
                'version' => $workflow->version,
                'schema' => $workflow->schema,
            ],
            // What this host can actually run. The editor lists kinds from the
            // installed -ui packages; this is the PHP side's answer to the same
            // question, and a difference between them is a finding rather than a
            // cosmetic mismatch.
            'kinds' => array_map(
                static fn (array $item): array => [
                    'kind' => $item['kind'],
                    'title' => $item['title'] ?? $item['kind'],
                    'service' => $item['service'],
                    'role' => $item['role'],
                ],
                ConnectorIndex::fromSnapshot()->items,
            ),
            'runs' => $workflow->runs()->latest('id')->limit(20)->get()
                ->map(fn ($run): array => [
                    'id' => $run->id,
                    'key' => $run->run_key,
                    'status' => $run->status,
                    'startedAt' => $run->created_at?->toIso8601String(),
                ])
                ->all(),
            'parity' => $this->parityFor($workflow),
        ]);
    }

    /**
     * The last parity check for this flow, read from the ledger.
     *
     * Not a flash. A flash shows the comparison once and loses it on refresh,
     * and "what did the three engines say about this flow" is a question with a
     * durable answer — the rows are in `lane_runs` either way.
     *
     * @return array<string,mixed>|null
     */
    private function parityFor(Workflow $workflow): ?array
    {
        $rows = LaneRun::latestBatchFor($workflow->id);

        if ($rows->isEmpty()) {
            return null;
        }

        return [
            'batch' => $rows->first()->batch,
            'digest' => substr((string) $rows->first()->graph_digest, 0, 12),
            // STALE when the graph has moved since: a comparison of a document
            // nobody is looking at any more must not read as a verdict on this one.
            'stale' => $rows->first()->graph_digest !== LaneRun::digestOf($workflow->schema),
            'at' => $rows->first()->created_at?->toIso8601String(),
            'agree' => $this->lanesAgree($rows),
            'hadGolden' => $rows->contains(fn (LaneRun $row): bool => $row->golden_failures !== null),
            'lanes' => $rows->map(fn (LaneRun $row): array => [
                'lane' => $row->lane,
                'engine' => $row->engine,
                'engineVersion' => $row->engine_version,
                'ok' => $row->ok,
                'error' => $row->error,
                'goldenFailures' => $row->golden_failures ?? [],
                'durationMs' => $row->duration_ms,
                'satisfiedGolden' => $row->satisfiedGolden(),
            ])->values()->all(),
        ];
    }

    /** @param Collection<int, LaneRun> $rows */
    private function lanesAgree(Collection $rows): bool
    {
        $ran = $rows->filter(fn (LaneRun $row): bool => $row->ok);

        return $ran->isNotEmpty()
            && $ran->count() === $rows->count()
            && $ran->map(fn (LaneRun $row): string => (string) json_encode($row->outputs['out'] ?? null))->unique()->count() === 1;
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'string'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        if (($from = $validated['from'] ?? null) !== null) {
            $graph = ParitySuite::load()->graph($from);
            $workflow = Workflow::create([
                'name' => $graph->title,
                'schema' => $graph->schema,
                'version' => 1,
            ]);

            return to_route('flows.show', $workflow)->with('status', "Created from the {$from} parity graph.");
        }

        $workflow = Workflow::create([
            'name' => $validated['name'] ?? 'Untitled flow',
            // `version: 1` on the DOCUMENT, not only the row. Both the TypeScript
            // and Python engines refuse a schema without it, so an empty flow
            // saved without one is a flow the editor cannot open.
            'schema' => ['version' => 1, 'graph' => ['nodes' => [], 'edges' => []]],
            'version' => 1,
        ]);

        return to_route('flows.show', $workflow)->with('status', 'Created.');
    }

    public function update(Request $request, Workflow $workflow): RedirectResponse
    {
        $validated = $request->validate(['schema' => ['required', 'array']]);
        $schema = $validated['schema'];

        // Refused HERE, where a person can see why. A stored graph that cannot
        // import is a flow that looks fine in the list and fails whenever
        // anybody triggers it — and the import is strict for the same reason the
        // lanes are: a document one engine accepts and another refuses is not a
        // document.
        $imported = $this->flow->import($schema, lenient: false);

        if (! $imported->ok) {
            throw ValidationException::withMessages([
                'schema' => array_map(
                    static fn ($issue): string => ($issue->nodeId ?? $issue->edgeId ?? 'graph').': '.$issue->message,
                    $imported->errors(),
                ),
            ]);
        }

        $workflow->update([
            'schema' => $schema,
            // The engine versions a workflow so an edit is not a silent overwrite
            // of the document a queued run is still referring to.
            'version' => $workflow->version + 1,
        ]);

        return back()->with('status', "Saved as version {$workflow->version}.");
    }
}
