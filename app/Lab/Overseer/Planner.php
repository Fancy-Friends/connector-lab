<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

use App\Models\OverseerBatch;

/**
 * How the Overseer decides what to propose.
 *
 * A seam, because the reasoning and the GUARDS are different concerns and only
 * one of them is allowed to be clever. Everything that makes the Overseer safe —
 * propose-only, fake mode, strict import, the frozen spec — lives in
 * {@see Overseer} and applies to whatever planner is bound. A planner cannot
 * loosen them by being written differently.
 *
 * `CoveragePlanner` is deterministic and needs no model. An LLM-backed planner
 * implements this same interface, and the day one is bound the guards do not
 * move: a model that proposed a graph in live mode would have it refused by the
 * same check that refuses one from a bug here.
 */
interface Planner
{
    /** A short stable name, recorded on every proposal so a batch can say what produced it. */
    public function name(): string;

    /**
     * Design the workflows this brief asks for.
     *
     * The batch is passed so a model-backed planner can scope its session to
     * THIS pass — one fresh scope per run, never a thread that replays every
     * earlier pass into the next. A deterministic planner ignores it.
     *
     * @return list<Proposal>
     */
    public function plan(Spec $spec, OverseerBatch $batch): array;
}
