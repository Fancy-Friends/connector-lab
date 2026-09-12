<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

/**
 * One designed workflow, before anybody has agreed to it.
 *
 * `rationale` is required, not decorative: a proposal a reviewer cannot evaluate
 * without re-deriving the reasoning is a proposal they will accept on trust, and
 * accepting on trust is the failure the review step exists to prevent.
 */
final class Proposal
{
    /**
     * @param  array<string,mixed>  $graph  a WorkflowSchema
     * @param  list<string>  $covers  the connector kinds this graph exercises
     */
    public function __construct(
        public readonly string $title,
        public readonly string $rationale,
        public readonly array $graph,
        public readonly array $covers,
    ) {}
}
