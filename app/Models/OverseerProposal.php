<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A designed workflow, and what was decided about it.
 *
 * `status` has three values and the middle one is the point: `proposed` means
 * nobody has looked. Accepting creates the flow; rejecting records a reason. A
 * rejection with no reason is indistinguishable from one nobody read, and the
 * difference is the whole review.
 */
class OverseerProposal extends Model
{
    public const PROPOSED = 'proposed';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'batch', 'planner', 'spec', 'spec_digest', 'title', 'rationale',
        'graph', 'graph_digest', 'covers', 'status', 'workflow_id', 'decided_reason', 'decided_at',
    ];

    protected $casts = [
        'spec' => 'array',
        'graph' => 'array',
        'covers' => 'array',
        'decided_at' => 'datetime',
    ];

    public function isDecided(): bool
    {
        return $this->status !== self::PROPOSED;
    }
}
