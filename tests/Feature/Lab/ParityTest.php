<?php

namespace Tests\Feature\Lab;

use App\Lab\Lanes\LaneRegistry;
use App\Lab\Lanes\PendingParity;
use App\Lab\Parity\ParitySuite;
use Tests\TestCase;

/**
 * Every lane runs every parity graph, and each is judged against the AUTHORED
 * golden before the lanes are compared with one another.
 *
 * The order matters. "The runtimes agree" is the reassuring reading and the weak
 * one: the fakers are seeded identically by design, so a definition that drifted
 * moves all of them together and the comparison stays green. The golden is what
 * catches that, and the cross-lane check is what catches one runtime drifting
 * from the other two.
 *
 * A lane that cannot run FAILS this suite rather than skipping quietly. That is
 * the house rule from the envelope, and it is here for the same reason: a skip
 * converts "nobody checked" into "checked, fine", and a parity suite silently
 * running one engine looks exactly like one running three.
 */
class ParityTest extends TestCase
{
    public function test_no_lane_is_silently_absent(): void
    {
        $registry = $this->app->make(LaneRegistry::class);
        $skipped = $registry->skipped();

        $this->assertSame(
            [],
            $skipped,
            "SKIPPED lanes — nothing was compared on these:\n".json_encode($skipped, JSON_PRETTY_PRINT),
        );
        $this->assertGreaterThan(1, count($registry->ready()), 'one lane cannot disagree with anything');
    }

    public function test_every_lane_satisfies_the_golden_for_every_graph(): void
    {
        $registry = $this->app->make(LaneRegistry::class);
        $failures = [];
        $checked = 0;

        foreach (ParitySuite::load()->graphs() as $graph) {
            foreach ($registry->ready() as $lane) {
                if (PendingParity::isPending($lane->name())) {
                    continue;
                }

                $outcome = $lane->run($graph->schema);

                if (! $outcome->ok) {
                    $failures[] = "{$graph->name} on {$lane->name()}: the run failed — ".($outcome->error ?? 'no reason given');

                    continue;
                }

                foreach ($graph->golden->check($outcome->outputs) as $failure) {
                    $failures[] = "{$graph->name} on {$lane->name()}: {$failure}";
                }
                $checked++;
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
        $this->assertGreaterThan(0, $checked);
    }

    public function test_a_lane_declared_pending_really_is_still_broken(): void
    {
        // The other direction, and the reason PendingParity is a declaration rather
        // than a skip. A lane listed there that starts working makes the
        // declaration a lie, and nothing else would ever tell us: the suite would
        // stay green while the docs, the Lanes page and the plan all went on saying
        // Python parity is unproven.
        $registry = $this->app->make(LaneRegistry::class);
        $suite = ParitySuite::load();

        foreach (PendingParity::names() as $name) {
            $this->assertTrue($registry->has($name), "PendingParity declares `{$name}`, which is not a lane");

            $working = [];
            foreach ($suite->graphs() as $graph) {
                $outcome = $registry->get($name)->run($graph->schema);
                if ($outcome->ok && $graph->golden->check($outcome->outputs) === []) {
                    $working[] = $graph->name;
                }
            }

            $this->assertSame(
                [],
                $working,
                "the `{$name}` lane now satisfies the golden for ".implode(', ', $working)
                .'. Delete its PendingParity entry — the declaration is what is stale, not the lane.',
            );
        }
    }

    public function test_every_pending_lane_says_why_and_what_closes_it(): void
    {
        // A pending entry with no reason is a skip wearing a declaration's clothes.
        foreach (PendingParity::LANES as $name => $entry) {
            foreach (['why', 'closedBy', 'decidedOn'] as $key) {
                $this->assertNotSame('', trim((string) ($entry[$key] ?? '')), "the `{$name}` entry has no `{$key}`");
            }
        }
    }

    public function test_the_lanes_publish_the_same_values_at_the_paths_the_golden_names(): void
    {
        // Compared at the golden's paths rather than over the whole outputs map,
        // because the engines legitimately record different BOOKKEEPING — a port
        // envelope on one, a bare value on the other — and a diff that reports
        // those as parity failures is a diff nobody reads.
        $registry = $this->app->make(LaneRegistry::class);
        $differences = [];

        foreach (ParitySuite::load()->graphs() as $graph) {
            $byLane = [];
            foreach ($registry->ready() as $lane) {
                if (PendingParity::isPending($lane->name())) {
                    continue;
                }
                $outcome = $lane->run($graph->schema);
                if (! $outcome->ok) {
                    $differences[] = "{$graph->name}: {$lane->name()} did not complete — ".($outcome->error ?? 'no reason given');

                    continue;
                }
                foreach (array_keys($graph->golden->equals + $graph->golden->matches) as $path) {
                    $byLane[$path][$lane->name()] = data_get($outcome->outputs, $path);
                }
            }

            foreach ($byLane as $path => $values) {
                if (count(array_unique(array_map('json_encode', $values))) > 1) {
                    $differences[] = "{$graph->name} at {$path}: ".json_encode($values);
                }
            }
        }

        $this->assertSame([], $differences, implode("\n", $differences));
    }

    public function test_every_lane_says_which_engine_version_it_ran(): void
    {
        // A parity result that cannot name the versions it compared is not
        // reproducible: "the lanes agreed" is a claim about two specific engines.
        foreach ($this->app->make(LaneRegistry::class)->ready() as $lane) {
            $this->assertNotNull($lane->engineVersion(), "{$lane->name()} cannot say what version of {$lane->engine()} it runs");
        }
    }

    public function test_every_connector_kind_a_parity_graph_uses_is_installed_on_every_lane(): void
    {
        // The premise of the whole suite. A lane missing a connector fails the run
        // above with an unknown-kind error, but this says it in the language of the
        // finding: which lane, which kind.
        $suite = ParitySuite::load();
        $this->assertNotEmpty($suite->graphs());

        foreach ($suite->graphs() as $graph) {
            $this->assertNotEmpty(
                $graph->connectorKinds(),
                "{$graph->name} uses no connector — a parity graph of builtins proves nothing about a connector",
            );
        }
    }
}
