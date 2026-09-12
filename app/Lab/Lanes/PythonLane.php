<?php

declare(strict_types=1);

namespace App\Lab\Lanes;

use Illuminate\Support\Facades\Process;

/**
 * The Python lane: `fancy-flow` from PyPI, in a child process.
 *
 * Same protocol as the Node lane — one JSON object in on stdin, one out on stdout
 * — and for the same reason: what the lanes report has to have the same shape, or
 * the comparison is measuring the adapters.
 *
 * It runs in a venv under `lanes/python/.venv` so installing 23 `fancy-<slug>`
 * packages does not write into whatever Python this machine has on PATH.
 *
 * **`unavailable()` is about the ENGINE, not about a kind.** Python being absent
 * makes the lane unrunnable; a connector shipping no `flow` module makes one
 * GRAPH fail, loudly, naming the kind. Those are different findings and the
 * second must not be reported as a skip — a lane that skips because it is missing
 * the connector under test is how "nobody checked" comes to read as "fine".
 */
final class PythonLane implements Lane
{
    private const RUNNER = 'lanes/python/run.py';

    /**
     * The version that owns connector discovery.
     *
     * 0.19.0 added `load_installed_kinds()` and the
     * `[project.entry-points."fancy_flow.nodes"]` group. Below it the runner finds
     * no connectors at all — and would report every package as declaring no entry
     * point, which is true and misleading: the engine has nothing to read them
     * with. A wrong diagnosis is worse than a missing one, so the lane refuses.
     */
    public const MINIMUM_ENGINE = '0.19.0';

    public function name(): string
    {
        return 'python';
    }

    public function language(): string
    {
        return 'Python';
    }

    public function engine(): string
    {
        return 'fancy-flow';
    }

    public function unavailable(): ?string
    {
        if (! is_file(base_path(self::RUNNER))) {
            return 'the lane runner is missing at '.self::RUNNER;
        }
        if (! PythonEnv::hasVenv()) {
            return 'no venv at lanes/python/.venv — run `php artisan lab:lanes:setup`';
        }
        if (($version = $this->engineVersion()) === null) {
            return $this->engine().' is not installed in the venv — run `php artisan lab:lanes:setup`';
        }
        if (version_compare($version, self::MINIMUM_ENGINE, '<')) {
            return $this->engine()." {$version} is older than ".self::MINIMUM_ENGINE
                .', which is the version that discovers connector kinds — run `php artisan lab:lanes:setup`';
        }

        return null;
    }

    public function engineVersion(): ?string
    {
        if (! PythonEnv::hasVenv()) {
            return null;
        }

        $result = Process::timeout(60)->run([
            PythonEnv::venvPython(),
            '-c',
            'from importlib.metadata import version; print(version("fancy-flow"))',
        ]);

        return $result->successful() && trim($result->output()) !== '' ? trim($result->output()) : null;
    }

    public function run(array $schema, array $initialInputs = []): LaneOutcome
    {
        if (($why = $this->unavailable()) !== null) {
            return LaneOutcome::failed($this->name(), $why);
        }

        // The same derived identity as the other lanes — see PhpLane::runIdentityFor.
        $payload = json_encode([
            'schema' => $schema,
            'initialInputs' => $initialInputs,
            'run' => PhpLane::runIdentityFor($schema),
        ]);

        $result = Process::path(base_path())
            ->timeout(120)
            ->input((string) $payload)
            ->run([PythonEnv::venvPython(), self::RUNNER]);

        if ($result->exitCode() !== 0) {
            return LaneOutcome::failed(
                $this->name(),
                'the runner exited '.$result->exitCode().': '.trim($result->errorOutput() ?: $result->output()),
                $this->engineVersion(),
            );
        }

        $decoded = json_decode(trim($result->output()), true);

        if (! is_array($decoded)) {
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
            engineVersion: $decoded['engineVersion'] ?? $this->engineVersion(),
            durationMs: isset($decoded['durationMs']) ? (int) $decoded['durationMs'] : null,
        );
    }

    /**
     * What this lane could not load, in its own words.
     *
     * The runner reports every installed connector that ships no `flow` module.
     * Surfaced as a first-class question because the answer is the whole state of
     * Python parity, and reading it off a failed run's error string is how it
     * stays invisible.
     *
     * @return list<string>
     */
    public function notes(array $schema = ['version' => 1, 'graph' => ['nodes' => [], 'edges' => []]]): array
    {
        if ($this->unavailable() !== null) {
            return [];
        }

        $result = Process::path(base_path())
            ->timeout(120)
            ->input((string) json_encode(['schema' => $schema]))
            ->run([PythonEnv::venvPython(), self::RUNNER]);

        $decoded = json_decode(trim($result->output()), true);

        return is_array($decoded) ? array_values((array) ($decoded['notes'] ?? [])) : [];
    }
}
