<?php

namespace Tests\Feature\Lab;

use App\Lab\Lanes\LaneRegistry;
use App\Lab\Lanes\PendingParity;
use App\Lab\Lanes\PhpLane;
use App\Lab\Parity\ParitySuite;
use App\Models\LaneRun;
use ParticleAcademy\Conformance\Conformance;
use Tests\TestCase;

/**
 * The lab's golden is the estate's golden — read from `fancy-conformance`, never
 * held here.
 *
 * The case was authored here and LANDED there (`flow/connector-runs`, 0.21.0),
 * red first, so the lab and the conformance suite cannot hold two goldens that
 * disagree. Loaded through the package's own loader, never by transcribing rows:
 * that rule has already bitten upstream, where a hand-copied duplicate agreed
 * with its source right up until someone added a row to one of them.
 *
 * Three of the suite's four rules for a consuming repo are asserted here — a
 * missing toolchain is a failure, the pinned version is printed AND asserted,
 * every skip is named — and the fourth (run on every push) is the CI's.
 */
class ConformanceSourceTest extends TestCase
{
    /** The pin. "We're on an old fixture set" must be visible, not inferred. */
    public const PINNED = '0.26.0';

    public function test_the_lab_consumes_the_pinned_conformance_version(): void
    {
        fwrite(STDERR, "\nfancy-conformance ".Conformance::version().' (lab pins '.self::PINNED.")\n");

        $this->assertSame(self::PINNED, Conformance::version(), 'the installed fancy-conformance is not the version the lab pins — bump the pin deliberately');
        $this->assertSame(self::PINNED, ParitySuite::CONFORMANCE_VERSION);
    }

    public function test_every_parity_graph_is_a_conformance_case_and_nothing_else(): void
    {
        $cases = Conformance::cases('flow/connector-runs');
        $graphs = ParitySuite::load()->graphs();

        $this->assertNotEmpty($cases, 'the connector-runs suite has no cases — the loader read nothing');
        $this->assertSame(array_column($cases, 'id'), array_keys($graphs), 'the lab does not run exactly the suite\'s cases');

        foreach ($cases as $case) {
            $graph = $graphs[$case['id']];
            $this->assertSame($case['input']['schema'], $graph->schema, "{$case['id']}: the lab runs a different document from the case");
            $this->assertSame($case['expected']['paths']['equals'], $graph->golden->equals);
            $this->assertSame($case['expected']['paths']['matches'], $graph->golden->matches);
            $this->assertSame($case['expected']['paths']['deterministic'], $graph->golden->deterministic);
            $this->assertNotSame('', trim($graph->golden->why), "{$case['id']}: the golden carries no provenance");
        }
    }

    public function test_the_lab_holds_no_golden_of_its_own(): void
    {
        // One source. A local copy would agree with the table right up until
        // someone edited one of them.
        $this->assertDirectoryDoesNotExist(resource_path('parity/goldens'));
        $this->assertDirectoryDoesNotExist(resource_path('parity/flows'));
    }

    public function test_the_run_identity_is_the_derivation_the_case_states(): void
    {
        // `input.runIdentity.derivation`: "lab" + sha256(canonical json of
        // input.schema)[0:8]. Stated as data so every runner computes the same key
        // from the same case rather than trusting each other's copy. Canonical
        // here is what the lab already uses for a graph digest — keys sorted at
        // every depth, no whitespace — so the identity and the digest cannot drift.
        $schema = ParitySuite::load()->graph('0001-stripe-customer-fake')->schema;

        $this->assertSame(
            'lab'.substr(LaneRun::digestOf($schema), 0, 8),
            PhpLane::runIdentityFor($schema),
            'the PHP lane derives its run identity from something other than the canonical json the case names',
        );
    }

    public function test_a_skipped_language_in_the_table_is_a_lane_the_lab_declares_pending(): void
    {
        // The table says Python is red and why; the lab says the same in
        // PendingParity. Two declarations of one fact must agree, in both
        // directions — a language the table skips that the lab thinks is proven,
        // or the reverse, is the drift this test exists to catch.
        $skipped = [];
        foreach (Conformance::cases('flow/connector-runs') as $case) {
            foreach (array_keys($case['skip'] ?? []) as $language) {
                $skipped[] = $language;
                $this->assertNotSame('', trim((string) $case['skip'][$language]), "{$case['id']} skips {$language} with no reason");
            }
        }

        $this->assertSame(PendingParity::names(), array_values(array_unique($skipped)));
    }

    public function test_every_lane_the_table_does_not_skip_satisfies_the_case(): void
    {
        // The consuming rule: a missing toolchain is a FAILURE. A lane the table
        // expects to run and which cannot is red here, with its reason.
        $registry = $this->app->make(LaneRegistry::class);
        $failures = [];

        foreach (ParitySuite::load()->graphs() as $graph) {
            foreach ($registry->all() as $lane) {
                if (PendingParity::isPending($lane->name())) {
                    continue;
                }
                if (($why = $lane->unavailable()) !== null) {
                    $failures[] = "{$graph->name} on {$lane->name()}: cannot run — {$why}";

                    continue;
                }
                $outcome = $lane->run($graph->schema);
                if (! $outcome->ok) {
                    $failures[] = "{$graph->name} on {$lane->name()}: ".($outcome->error ?? 'failed with no reason');

                    continue;
                }
                foreach ($graph->golden->check($outcome->outputs) as $failure) {
                    $failures[] = "{$graph->name} on {$lane->name()}: {$failure}";
                }
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }
}
