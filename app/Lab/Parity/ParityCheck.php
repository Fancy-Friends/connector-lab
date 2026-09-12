<?php

declare(strict_types=1);

namespace App\Lab\Parity;

use App\Lab\Lanes\LaneRegistry;
use App\Models\LaneRun;
use Illuminate\Support\Str;

/**
 * Run one graph on every ready lane and record what each said.
 *
 * The verdict is deliberately TWO verdicts, never merged:
 *
 *  - **against the golden** — is each lane RIGHT? An authored expectation is the
 *    only thing that can catch all three runtimes drifting together, which is the
 *    realistic failure when they share one seeded faker and one definition.
 *  - **against each other** — do the lanes AGREE? This catches one runtime
 *    drifting from the other two, which a golden alone would only catch if it
 *    happened to assert the field that moved.
 *
 * Merging them into one green tick loses the distinction that matters: three
 * lanes agreeing on a wrong value is the reassuring reading, and it is the one
 * this lab exists to refuse.
 */
final class ParityCheck
{
    public function __construct(private readonly LaneRegistry $lanes) {}

    /**
     * @param  array<string,mixed>  $schema
     * @return array{batch: string, rows: list<LaneRun>, skipped: array<string,string>, agree: bool, differences: list<string>}
     */
    public function run(array $schema, string $graphName, ?Golden $golden = null, ?int $workflowId = null): array
    {
        $batch = (string) Str::ulid();
        $digest = LaneRun::digestOf($schema);
        $rows = [];

        foreach ($this->lanes->ready() as $lane) {
            $outcome = $lane->run($schema);
            $failures = $golden !== null && $outcome->ok ? $golden->check($outcome->outputs) : [];

            $rows[] = LaneRun::create([
                'batch' => $batch,
                'workflow_id' => $workflowId,
                'graph' => $graphName,
                'graph_digest' => $digest,
                'lane' => $lane->name(),
                'engine' => $lane->engine(),
                'engine_version' => $outcome->engineVersion,
                'ok' => $outcome->ok,
                'outputs' => $outcome->outputs,
                'logs' => $outcome->logs,
                'error' => $outcome->error,
                'golden_failures' => $failures,
                'duration_ms' => $outcome->durationMs,
            ]);
        }

        return [
            'batch' => $batch,
            'rows' => $rows,
            // Every lane that could not run, with its reason. Reported rather than
            // dropped: a comparison that quietly ran one engine looks exactly like
            // one that ran three.
            'skipped' => $this->lanes->skipped(),
            ...$this->compare($rows, $golden),
        ];
    }

    /**
     * Where the lanes disagree, at the paths the golden names.
     *
     * At those paths rather than over the whole outputs map, because the engines
     * legitimately record different BOOKKEEPING — TypeScript keeps a connector
     * node's value inside a `{__port, value}` envelope where PHP unwraps it — and
     * a diff reporting that as a parity failure is a diff nobody reads.
     *
     * @param  list<LaneRun>  $rows
     * @return array{agree: bool, differences: list<string>}
     */
    private function compare(array $rows, ?Golden $golden): array
    {
        $differences = [];

        foreach ($rows as $row) {
            if (! $row->ok) {
                $differences[] = "{$row->lane} did not complete: ".($row->error ?? 'no reason given');
            }
        }

        if ($golden !== null) {
            foreach (array_keys($golden->equals + $golden->matches) as $path) {
                $byLane = [];
                foreach ($rows as $row) {
                    if ($row->ok) {
                        $byLane[$row->lane] = data_get($row->outputs, $path);
                    }
                }
                if (count(array_unique(array_map(static fn ($v) => json_encode($v), $byLane))) > 1) {
                    $differences[] = "{$path}: ".json_encode($byLane);
                }
            }
        }

        return ['agree' => $differences === [], 'differences' => $differences];
    }
}
