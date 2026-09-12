<?php

declare(strict_types=1);

namespace App\Lab\Lanes;

/**
 * One language's engine, running the same WorkflowSchema as the others.
 *
 * Four engines read the one schema — `fancy-flow-php`,
 * `@particle-academy/fancy-flow`, `fancy-flow` on PyPI, and `fancy-flow-rs` —
 * and a connector ships a package per language. A lane is how the lab asks one
 * of them a question and gets a comparable answer back.
 *
 * Two rules the shape enforces:
 *
 *  - **`unavailable()` returns a REASON, not a boolean.** A lane that cannot run
 *    is reported with why — "python is not on PATH", "fancy-flow is not
 *    installed" — because a silent skip converts "nobody checked" into "checked,
 *    fine", which is the one failure this lab exists to make impossible.
 *  - **`run()` reports, it does not throw.** A graph referencing a kind this
 *    host has not installed is a finding, and a finding has to survive to be
 *    compared against the other lanes.
 */
interface Lane
{
    /** The stable id: `php`, `node`, `python`, `rust`. */
    public function name(): string;

    /** What a reader calls it: `PHP`, `Node`, `Python`. */
    public function language(): string;

    /** The engine package this lane runs — the thing a version belongs to. */
    public function engine(): string;

    /** Null when this lane can run; otherwise WHY it cannot, in one sentence. */
    public function unavailable(): ?string;

    /** The engine version actually present, or null when it cannot be read. */
    public function engineVersion(): ?string;

    /**
     * Run a WorkflowSchema and report what came back.
     *
     * @param  array<string,mixed>  $schema  `{graph: {nodes, edges}}`, unchanged
     * @param  array<string,array<string,mixed>>  $initialInputs  keyed by entry node id
     */
    public function run(array $schema, array $initialInputs = []): LaneOutcome;
}
