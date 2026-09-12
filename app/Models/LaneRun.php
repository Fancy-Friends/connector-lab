<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
}
