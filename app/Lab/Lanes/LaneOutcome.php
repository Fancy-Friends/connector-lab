<?php

declare(strict_types=1);

namespace App\Lab\Lanes;

/**
 * What one lane published for one graph.
 *
 * Deliberately the same shape from every lane, whether the engine ran in this
 * process or in another language behind a pipe: the comparison is only as good
 * as the sameness of what is being compared.
 */
final class LaneOutcome
{
    /**
     * @param  array<string,mixed>  $outputs  keyed by node id, exactly as the engine published them
     * @param  list<array{level: string, message: string, nodeId?: string}>  $logs
     */
    public function __construct(
        public readonly string $lane,
        public readonly bool $ok,
        public readonly array $outputs = [],
        public readonly array $logs = [],
        public readonly ?string $error = null,
        public readonly ?string $engineVersion = null,
        public readonly ?int $durationMs = null,
    ) {}

    public static function failed(string $lane, string $error, ?string $engineVersion = null): self
    {
        return new self(lane: $lane, ok: false, error: $error, engineVersion: $engineVersion);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'lane' => $this->lane,
            'ok' => $this->ok,
            'outputs' => $this->outputs,
            'logs' => $this->logs,
            'error' => $this->error,
            'engineVersion' => $this->engineVersion,
            'durationMs' => $this->durationMs,
        ];
    }
}
