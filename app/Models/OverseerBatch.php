<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One planning pass: what was asked, what was proposed, and what was not.
 *
 * `status` has four values and the two in the middle are why it is a row: a pass
 * that is `queued` or `running` is one a page can show honestly instead of
 * blocking a request on. `failed` carries the planner's own error — a pass that
 * died is a different fact from a pass that found nothing.
 *
 * Also the PARTICIPANT for a model-backed pass: the Prism harness scopes a
 * session to any Eloquent model, and scoping to the batch gives one fresh scope
 * per run — which is what stops every earlier pass being replayed into this one.
 */
class OverseerBatch extends Model
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $fillable = [
        'key', 'planner', 'spec', 'spec_digest', 'status',
        'uncovered', 'outside_brief', 'refused', 'error', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'spec' => 'array',
        'uncovered' => 'array',
        'outside_brief' => 'array',
        'refused' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function proposals(): HasMany
    {
        return $this->hasMany(OverseerProposal::class, 'batch', 'key');
    }

    public function isSettled(): bool
    {
        return in_array($this->status, [self::DONE, self::FAILED], true);
    }
}
