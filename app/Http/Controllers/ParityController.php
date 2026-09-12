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

        // The rows are the record; the flow page reads the latest batch from the
        // ledger. Only the SKIPPED lanes come back as a flash, because a lane that
        // did not run leaves no row to be read — and that absence is precisely
        // what must not pass silently.
        $status = sprintf('%d lane(s) compared.', count($result['rows']));
        if ($result['skipped'] !== []) {
            $status .= ' Nothing was compared on: '.implode('; ', array_map(
                static fn (string $lane, string $why): string => "{$lane} ({$why})",
                array_keys($result['skipped']),
                array_values($result['skipped']),
            ));
        }

        return back()->with('status', $status);
    }
}
