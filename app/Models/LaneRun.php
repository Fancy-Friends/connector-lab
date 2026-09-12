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
     * Canonical JSON — keys sorted at every depth — so the digest moves when the
     * graph moves and not when a key order does.
     */
    public static function digestOf(array $schema): string
    {
        return hash('sha256', self::canonical($schema));
    }

    private static function canonical(mixed $value): string
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value);
            }
            $parts = [];
            foreach ($value as $key => $item) {
                $parts[] = json_encode((string) $key).':'.self::canonical($item);
            }

            return array_is_list($value) ? '['.implode(',', $parts).']' : '{'.implode(',', $parts).'}';
        }

        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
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
