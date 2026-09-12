<?php

declare(strict_types=1);

namespace App\Lab\Lanes;

use App\Lab\InstalledPackages;
use Illuminate\Support\Facades\Process;

/**
 * The Node lane: `@particle-academy/fancy-flow`, in a child process.
 *
 * A child process rather than an embedded runtime, because comparing two engines
 * means running them both and an engine sharing a process with its comparison
 * gets to share state with it. The protocol is deliberately dull — one JSON
 * object in on stdin, one JSON object out on stdout — so the answer this lane
 * reports has the same shape as every other lane's.
 *
 * The runner is `lanes/node/run.mjs`, and it loads every installed `-js` package
 * to register its kinds. Both halves are derived from what is installed: neither
 * lane holds a list of providers that could disagree with the other's.
 */
final class NodeLane implements Lane
{
    private const RUNNER = 'lanes/node/run.mjs';

    public function name(): string
    {
        return 'node';
    }

    public function language(): string
    {
        return 'Node';
    }

    public function engine(): string
    {
        return '@particle-academy/fancy-flow';
    }

    public function unavailable(): ?string
    {
        if (! is_file(base_path(self::RUNNER))) {
            return 'the lane runner is missing at '.self::RUNNER;
        }
        if ($this->nodeVersion() === null) {
            return 'node is not on PATH — install Node 20+ to run this lane';
        }
        if (! is_dir(base_path('node_modules/@particle-academy/fancy-flow'))) {
            return $this->engine().' is not installed — run `npm install`';
        }

        return null;
    }

    public function engineVersion(): ?string
    {
        return InstalledPackages::fromLocks()->version($this->engine());
    }

    public function run(array $schema, array $initialInputs = []): LaneOutcome
    {
        if (($why = $this->unavailable()) !== null) {
            return LaneOutcome::failed($this->name(), $why);
        }

        // The SAME identity the PHP lane derives, so every lane sends the same
        // idempotency key for the same step and parity covers the key too.
        $payload = json_encode([
            'schema' => $schema,
            'initialInputs' => $initialInputs,
            'run' => PhpLane::runIdentityFor($schema),
        ]);

        $result = Process::path(base_path())
            ->timeout(120)
            ->input((string) $payload)
            ->run(['node', self::RUNNER]);

        // The runner exits 0 even when the RUN failed — a lane reports, and a
        // non-zero exit here means the runner itself did not get to speak.
        if ($result->exitCode() !== 0) {
            return LaneOutcome::failed(
                $this->name(),
                'the runner exited '.$result->exitCode().': '.trim($result->errorOutput() ?: $result->output()),
                $this->engineVersion(),
            );
        }

        $decoded = json_decode(trim($result->output()), true);

        if (! is_array($decoded)) {
            // Almost always a connector or a dependency writing to stdout, which
            // corrupts the answer. Said plainly, because a truncated JSON error
            // reads as a broken lane rather than as a stray console.log.
            return LaneOutcome::failed(
                $this->name(),
                'the runner did not answer with JSON — something else wrote to stdout: '.mb_substr(trim($result->output()), 0, 300),
                $this->engineVersion(),
            );
        }

        return new LaneOutcome(
            lane: $this->name(),
            ok: (bool) ($decoded['ok'] ?? false),
            outputs: (array) ($decoded['outputs'] ?? []),
            logs: array_values((array) ($decoded['logs'] ?? [])),
            error: $decoded['error'] ?? null,
            // The engine version the RUNNER read, which is the copy that actually
            // ran. The lockfile is a claim about that; this is the observation.
            engineVersion: $decoded['engineVersion'] ?? $this->engineVersion(),
            durationMs: isset($decoded['durationMs']) ? (int) $decoded['durationMs'] : null,
        );
    }

    private function nodeVersion(): ?string
    {
        $result = Process::timeout(30)->run(['node', '--version']);

        return $result->successful() ? trim($result->output()) : null;
    }
}
