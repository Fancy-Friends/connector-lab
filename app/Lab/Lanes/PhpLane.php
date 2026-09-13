<?php

declare(strict_types=1);

namespace App\Lab\Lanes;

use App\Lab\InstalledPackages;
use App\Models\LaneRun;
use FancyFlow\Laravel\FancyFlowManager;
use FancyFlow\Runtime\RunEvent;
use FancyFlow\Runtime\RunOptions;
use Throwable;

/**
 * The PHP lane: `fancy-flow-php`, in this process.
 *
 * It runs through the APPLICATION's manager — the same `NodeKindRegistry` and
 * `ExecutorRegistry` a request resolves against, discovered from the installed
 * connector packages. A lane that built its own registries would be testing a
 * copy: the defect that shape hides is a kind the app has and the lane has not,
 * which is precisely the failure the lab was built to catch.
 *
 * Synchronous on purpose. Durable runs go through `FancyFlow::dispatch()` and
 * the queue; a parity comparison wants the answer, in order, now.
 */
final class PhpLane implements Lane
{
    public function __construct(private readonly FancyFlowManager $flow) {}

    public function name(): string
    {
        return 'php';
    }

    public function language(): string
    {
        return 'PHP';
    }

    public function engine(): string
    {
        return 'particle-academy/fancy-flow-php';
    }

    public function unavailable(): ?string
    {
        // The engine is a composer dependency of this app. If it were missing the
        // app would not boot, so this lane is unavailable only in ways worth
        // saying out loud.
        if (! class_exists(FancyFlowManager::class)) {
            return 'fancy-flow-php is not installed — composer require particle-academy/fancy-flow-php';
        }

        return null;
    }

    public function engineVersion(): ?string
    {
        return InstalledPackages::fromLocks()->version($this->engine());
    }

    public function run(array $schema, array $initialInputs = []): LaneOutcome
    {
        $logs = [];
        $started = hrtime(true);

        try {
            // STRICTLY, and explicitly.
            //
            // `FancyFlow::run()` imports through `toGraph()`, which passes
            // `lenient: true` for every caller — so a document with no `version`
            // runs here and is REFUSED by the TypeScript twin's
            // `importWorkflow()`, which defaults to strict. The lab found that by
            // handing one file to two engines, which is the only way it could be
            // found. A graph one lane accepts and another rejects is not one
            // graph, and comparing what they produced would be comparing two
            // different questions. See ImportStrictnessTest.
            $imported = $this->flow->import($schema, lenient: false);

            if (! $imported->ok) {
                return new LaneOutcome(
                    lane: $this->name(),
                    ok: false,
                    error: implode('; ', array_map(
                        static fn ($issue): string => ($issue->nodeId ?? $issue->edgeId ?? 'graph').': '.$issue->message,
                        $imported->errors(),
                    )) ?: 'the graph did not import',
                    engineVersion: $this->engineVersion(),
                    durationMs: self::sinceMs($started),
                );
            }

            $result = $this->flow->run(
                $imported->graph,
                $initialInputs,
                function (RunEvent $event) use (&$logs): void {
                    if ($event->type === RunEvent::LOG) {
                        $logs[] = array_filter([
                            'level' => $event->level ?? 'info',
                            'message' => $event->message ?? '',
                            'nodeId' => $event->nodeId,
                        ], static fn ($v) => $v !== null);
                    }
                },
                // The identity goes in RunOptions, not in `runId`.
                //
                // `runId` only LABELS the event stream; `$ctx->run` — which is what
                // a connector derives an idempotency key from — comes from
                // `RunOptions::$run`, and the manager does not pass one through.
                // Setting `runId` alone left every connector still seeing no
                // identity, which is a fix that changes nothing and reads like one
                // that worked.
                options: new RunOptions(
                    initialInputs: $initialInputs,
                    run: self::runIdentityFor($schema),
                ),
                runId: self::runIdentityFor($schema),
                // A parity run must not dispatch the app's WorkflowFinished /
                // WorkflowFailed events: it is a measurement, not an automation,
                // and a listener acting on it would make the measurement a side
                // effect.
                emitTerminalEvents: false,
            );
        } catch (Throwable $e) {
            // A lane REPORTS. An import failure — a kind this host has not
            // installed is the common one — has to survive to be compared with
            // what the other lanes said about the same graph.
            return new LaneOutcome(
                lane: $this->name(),
                ok: false,
                logs: $logs,
                error: $e->getMessage(),
                engineVersion: $this->engineVersion(),
                durationMs: self::sinceMs($started),
            );
        }

        return new LaneOutcome(
            lane: $this->name(),
            ok: $result->ok,
            outputs: self::plain($result->outputs),
            logs: $logs,
            error: $result->error,
            engineVersion: $this->engineVersion(),
            durationMs: self::sinceMs($started),
        );
    }

    /**
     * A run identity derived from the GRAPH, shared by every lane.
     *
     * Two reasons, and the second is why it is derived rather than minted.
     *
     * Some connectors REFUSE to write without one. Stripe warns and proceeds;
     * Discord raises `an idempotencyKey is required`. The engine deliberately does
     * not default an identity — a minted-per-call key changes on every whole-run
     * retry, which is exactly what an idempotency key exists to prevent — so a
     * synchronous caller has to supply one, and a lane that did not could never run
     * those connectors at all.
     *
     * Deriving it from the graph digest makes the key IDENTICAL on every lane and
     * on every run of an unchanged graph. That is the stronger property: the three
     * runtimes then send the same idempotency key for the same step, so parity
     * covers the key as well as the payload. A per-lane random identity would have
     * made that one field differ forever, for no reason anybody could see.
     *
     * The derivation is the conformance case's, not the lab's: `"lab" +
     * sha256(canonicalJson(schema))[0:8]`, with `canonicalJson` defined ONCE on
     * the case (`input.runIdentity.canonicalJson`) and implemented here by
     * `LaneRun::digestOf`. Every runner of that suite — this lab's three lanes
     * and anybody else's — derives the same key from the same document, which is
     * what lets the resulting literal be pinned and disagreed about.
     *
     * SHORT, and that started as a finding rather than a preference.
     * `<runKey>:<nodeId>` is what a connector receives, and Discord declares
     * `idempotencyMaxLength: 25`; `Idempotency::fit()` shortened only at the
     * catalogue-wide 255, so a legitimate engine-derived key was refused by the
     * connector's own validation. fancy-connector-core 0.4.0 closed that and the
     * emitter now passes each provider's limit through — the short key is kept
     * because a stable short key is good practice, not because it is required.
     */
    public static function runIdentityFor(array $schema): string
    {
        return 'lab'.substr(LaneRun::digestOf($schema), 0, 8);
    }

    /**
     * Outputs as JSON-shaped arrays, whatever an executor returned.
     *
     * The other lanes answer over a pipe, so theirs arrive decoded from JSON. A
     * PHP object here (a `ConnectorResult`, a `stdClass` from a `json`-encoded
     * body) would compare unequal to the same value from Node for a reason that
     * has nothing to do with either engine.
     *
     * @param  array<string,mixed>  $outputs
     * @return array<string,mixed>
     */
    private static function plain(array $outputs): array
    {
        $encoded = json_encode($outputs);

        return $encoded === false ? $outputs : (array) json_decode($encoded, true);
    }

    private static function sinceMs(int|float $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
