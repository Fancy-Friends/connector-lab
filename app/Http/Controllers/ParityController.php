<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Lab\Parity\ParityCheck;
use App\Lab\Parity\ParitySuite;
use FancyFlow\Laravel\Models\Workflow;
use Illuminate\Http\RedirectResponse;

/**
 * Run one flow on every lane and record what each engine said.
 *
 * Synchronous, unlike a real run. A parity check is a MEASUREMENT — somebody is
 * looking at the answer — and queueing it would mean the page could only ever
 * show a result from some earlier moment. The graphs are fake-mode by
 * construction, so there is no network to wait for.
 */
final class ParityController extends Controller
{
    public function __construct(private readonly ParityCheck $check) {}

    public function store(Workflow $workflow): RedirectResponse
    {
        $name = $workflow->name ?: "flow-{$workflow->id}";

        // A golden when this flow came from the parity suite, and none otherwise.
        // A hand-drawn flow can still be compared ACROSS lanes; what it cannot
        // have is an authored expectation, and pretending otherwise would be a
        // golden captured from a run — the exact thing the suite refuses.
        $golden = null;
        foreach (ParitySuite::load()->graphs() as $graph) {
            if ($graph->title === $workflow->name) {
                $golden = $graph->golden;
                $name = $graph->name;
                break;
            }
        }

        $result = $this->check->run($workflow->schema, $name, $golden, $workflow->id);

        return back()->with('parity', [
            'batch' => $result['batch'],
            'agree' => $result['agree'],
            'differences' => $result['differences'],
            'skipped' => $result['skipped'],
            'hadGolden' => $golden !== null,
            'lanes' => array_map(static fn ($row): array => [
                'lane' => $row->lane,
                'engine' => $row->engine,
                'engineVersion' => $row->engine_version,
                'ok' => $row->ok,
                'error' => $row->error,
                'goldenFailures' => $row->golden_failures ?? [],
                'durationMs' => $row->duration_ms,
            ], $result['rows']),
        ]);
    }
}
