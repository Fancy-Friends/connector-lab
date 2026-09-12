<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use FancyFlow\Laravel\FancyFlowManager;
use FancyFlow\Laravel\Models\Workflow;
use FancyFlow\Laravel\Models\WorkflowRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Runs — queued through the engine, never executed in the request.
 *
 * `FancyFlow::dispatch()` writes a `WorkflowRun` and enqueues it, so a run
 * survives the request that started it and a worker killed mid-run resumes from
 * the last completed node. Running a graph inline would look identical in the
 * happy case and lose everything on a restart, which for a node marked
 * `unsafe-to-replay` means charging a card twice.
 */
final class RunController extends Controller
{
    public function __construct(private readonly FancyFlowManager $flow) {}

    public function index(): Response
    {
        return Inertia::render('runs/Index', [
            'runs' => WorkflowRun::query()
                ->with('workflow')
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (WorkflowRun $run): array => $this->summarise($run))
                ->all(),
        ]);
    }

    public function show(WorkflowRun $run): Response
    {
        return Inertia::render('runs/Show', [
            'run' => $this->summarise($run) + [
                'schema' => $run->schema,
                'outputs' => $run->outputs ?? [],
                'nodeOutputs' => $run->node_outputs ?? [],
                'events' => $run->events ?? [],
                'error' => $run->error ?? null,
                'initialInputs' => $run->initial_inputs ?? [],
            ],
        ]);
    }

    public function store(Request $request, Workflow $workflow): RedirectResponse
    {
        $validated = $request->validate([
            'entryNodes' => ['nullable', 'array'],
            'entryNodes.*' => ['string'],
        ]);

        $run = $this->flow->dispatch(
            $workflow->schema,
            workflowId: $workflow->id,
            // Which trigger is live. A graph may hold a `manual_trigger` beside the
            // event trigger that runs it for real, and both are entry points — so
            // without naming one, everything downstream of the trigger that did
            // NOT fire runs too.
            entryNodes: $validated['entryNodes'] ?? $this->manualTriggersIn($workflow),
        );

        return to_route('runs.show', $run)->with('status', 'Queued.');
    }

    /**
     * The manual triggers in a graph — the entry points a person clicking Run
     * means.
     *
     * Null when there are none, which leaves every entry point live: a graph with
     * no manual trigger has not said which branch a person meant, and guessing
     * one would silently disable the others.
     *
     * @return list<string>|null
     */
    private function manualTriggersIn(Workflow $workflow): ?array
    {
        $ids = [];
        foreach ((array) ($workflow->schema['graph']['nodes'] ?? []) as $node) {
            $kind = str_replace('@particle-academy/', '', (string) ($node['kind'] ?? ''));
            if ($kind === 'manual_trigger') {
                $ids[] = (string) $node['id'];
            }
        }

        return $ids === [] ? null : $ids;
    }

    /** @return array<string,mixed> */
    private function summarise(WorkflowRun $run): array
    {
        return [
            'id' => $run->id,
            'key' => $run->run_key,
            'status' => $run->status,
            'flow' => $run->workflow?->name ?: ($run->workflow_id ? "Flow {$run->workflow_id}" : 'Ad hoc'),
            'flowId' => $run->workflow_id,
            'nodes' => count($run->schema['graph']['nodes'] ?? []),
            'startedAt' => $run->created_at?->toIso8601String(),
            'finishedAt' => $run->updated_at?->toIso8601String(),
        ];
    }
}
