<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Lab\Overseer\Overseer;
use App\Models\OverseerBatch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Run one planning pass on the queue.
 *
 * Never in the request. A pass runs every proposal through the PHP lane before
 * storing it — 28 fake-mode graphs for the coverage planner, and a model turn on
 * top of that for a model-backed one — and a hosted PHP site has a small number
 * of workers. One pass in a request holds one of them for the duration, and every
 * other visitor gets an empty body.
 *
 * ONE attempt. A pass that failed is recorded on its row with the planner's own
 * error, and a retry would re-run a planner that may already have stored half its
 * proposals — the row is the record, not the job's exit code.
 */
final class PlanProposals implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $batchId) {}

    public function handle(Overseer $overseer): void
    {
        $batch = OverseerBatch::query()->find($this->batchId);

        if ($batch === null || $batch->isSettled()) {
            return;
        }

        $overseer->plan($batch);
    }
}
