<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What one lane published for one graph, in one parity check.
 *
 * Rows sharing a `batch` are the same graph on every lane — that grouping is the
 * comparison, and it is why a row records the graph's DIGEST rather than only its
 * name: an edit between two lanes' runs would otherwise read as the engines
 * disagreeing.
 */
class LaneRun extends Model
{
    protected $fillable = [
        'batch', 'workflow_id', 'graph', 'graph_digest', 'lane', 'engine', 'engine_version',
        'ok', 'outputs', 'logs', 'error', 'golden_failures', 'duration_ms',
    ];

    protected $casts = [
        'ok' => 'boolean',
        'outputs' => 'array',
        'logs' => 'array',
        'golden_failures' => 'array',
    ];

    /**
     * The frozen identity of a graph.
     *
     * Canonical JSON, in the form fancy-conformance DEFINES on the connector-runs
     * case (`input.runIdentity.canonicalJson`): keys sorted by code unit at every
     * depth, array order kept, separators `,` and `:` only, slashes and unicode
     * unescaped, numbers as they came. The run identity every lane sends is
     * derived from this digest, so the definition is not the lab's to vary — a
     * PHP runner and a Node runner must reach the same bytes from the same
     * document or they send different idempotency keys for the same step.
     *
     * Pinned by `CanonicalJsonTest`, which found this method emitting a LIST
     * with its indices as keys. It had been doing so since it was written, and
     * nothing noticed because the digest only ever met itself.
     */
    public static function digestOf(array $schema): string
    {
        return hash('sha256', self::canonical($schema));
    }

    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    private static function canonical(mixed $value): string
    {
        if (! is_array($value)) {
            return (string) json_encode($value, self::JSON | JSON_PRESERVE_ZERO_FRACTION);
        }

        // An empty PHP array is a list here, so `{}` in a document arrives as
        // `[]`: json_decode(assoc) — which the conformance loader itself uses —
        // has already lost the distinction and nothing downstream can recover
        // it. So the rule, now the definition's (fancy-conformance 0.21.2): an
        // EMPTY OBJECT canonicalises as `[]`. The Node lane applies it on its
        // side (`lanes/node/identity.mjs`); without it the two runtimes derive
        // different keys from the case graph, whose two node configs are `{}`.
        if (array_is_list($value)) {
            return '['.implode(',', array_map(self::canonical(...), $value)).']';
        }

        // SORT_STRING: bytewise, which is code-point order for UTF-8 — and PHP
        // has already turned "9" and "10" into integers, which the default
        // flags would order numerically.
        ksort($value, SORT_STRING);
        $parts = [];
        foreach ($value as $key => $item) {
            $parts[] = json_encode((string) $key, self::JSON).':'.self::canonical($item);
        }

        return '{'.implode(',', $parts).'}';
    }

    /** Did this row satisfy its golden? A run that completed is not the same as a run that was right. */
    public function satisfiedGolden(): bool
    {
        return $this->ok && ($this->golden_failures === null || $this->golden_failures === []);
    }

    /**
     * The most recent parity check for one flow — every lane's row from one batch.
     *
     * READ from the ledger rather than carried in a flash. A flash shows the result
     * once and is gone on refresh, which for a comparison somebody is reading off
     * the screen is the wrong lifetime: the question "what did the lanes say about
     * this flow" has a durable answer, and this is it.
     *
     * @return Collection<int, LaneRun>
     */
    public static function latestBatchFor(int $workflowId): Collection
    {
        $batch = static::query()->where('workflow_id', $workflowId)->max('batch');

        return $batch === null
            ? collect()
            : static::query()->where('batch', $batch)->orderBy('lane')->get();
    }
}
