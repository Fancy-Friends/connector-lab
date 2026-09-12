<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

use App\Models\OverseerProposal;

/**
 * One planning pass: what was proposed, and what was asked for and is missing.
 *
 * TWO gaps, deliberately not merged, because they mean different things and only
 * one of them is a defect:
 *
 *  - `uncovered` — the brief asked for a kind and nothing proposed covers it.
 *    That is the PLANNER failing at the job it was given.
 *  - `outsideBrief` — installed connectors this batch does not touch at all.
 *    That is SCOPE, and reporting it is what stops a narrow brief reading as
 *    full coverage. A one-connector brief has an empty `uncovered` and is not
 *    remotely coverage; without the second field, nothing on the page would say
 *    so.
 *
 * The first version of this class had only `uncovered`, which meant a batch could
 * truthfully report no gaps while exercising one connector out of twenty-eight.
 */
final class Batch
{
    /**
     * @param  list<OverseerProposal>  $proposals
     * @param  list<string>  $uncovered  kinds the brief ASKED for that nothing proposed covers — a planner fault
     * @param  list<string>  $outsideBrief  installed action kinds this batch does not cover at all — scope, not a fault
     * @param  list<array{title: string, covers: list<string>, why: string}>  $refused
     *                                                                                  designed but NOT stored, each with the reason — usually a finding about the
     *                                                                                  connector rather than about the planner
     */
    public function __construct(
        public readonly string $batch,
        public readonly string $planner,
        public readonly string $specDigest,
        public readonly array $proposals,
        public readonly array $uncovered,
        public readonly array $outsideBrief = [],
        public readonly array $refused = [],
    ) {}
}
