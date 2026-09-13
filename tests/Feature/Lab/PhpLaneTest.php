<?php

namespace Tests\Feature\Lab;

use App\Lab\Lanes\LaneRegistry;
use App\Lab\Parity\ParitySuite;
use Tests\TestCase;

/**
 * The PHP lane: `fancy-flow-php`, in this process, through the app's own
 * registries.
 *
 * It is checked against the AUTHORED golden, never against another lane. The
 * other two lanes exist to catch a runtime that drifted; this file exists to
 * catch all three drifting together, which no amount of cross-lane comparison
 * can see.
 */
class PhpLaneTest extends TestCase
{
    public function test_the_php_lane_is_available_here(): void
    {
        // fancy-flow-php is a composer dependency of this app, so a lane that
        // reports itself unavailable is a wiring fault, not a missing runtime —
        // and it would otherwise be reported as a skip and read as "fine".
        $lane = $this->app->make(LaneRegistry::class)->get('php');

        $this->assertNull($lane->unavailable());
        $this->assertNotNull($lane->engineVersion(), 'the lane cannot say which engine version it ran');
    }

    public function test_it_runs_the_parity_graph_and_satisfies_the_golden(): void
    {
        $graph = ParitySuite::load()->graph('0001-stripe-customer-fake');
        $lane = $this->app->make(LaneRegistry::class)->get('php');

        $outcome = $lane->run($graph->schema);

        $this->assertTrue($outcome->ok, 'the run failed: '.($outcome->error ?? 'no reason given'));
        $this->assertSame([], $graph->golden->check($outcome->outputs));
    }

    public function test_the_connector_ran_in_fake_mode_and_reached_no_network(): void
    {
        // The graph says `mode: fake`. If that were ignored the node would try to
        // reach api.stripe.com, and a lab whose parity suite quietly calls a
        // payment provider is not a lab.
        $graph = ParitySuite::load()->graph('0001-stripe-customer-fake');

        $outcome = $this->app->make(LaneRegistry::class)->get('php')->run($graph->schema);

        $this->assertSame('fake', $outcome->outputs['out']['mode'] ?? null);
    }

    public function test_the_same_graph_produces_the_same_bytes_twice(): void
    {
        // The faker is seeded from the node's config, so a second run of an
        // unchanged graph must publish an identical payload. Without this the
        // cross-lane comparison is untrustworthy in the boring direction: two
        // lanes could differ because either one is simply non-deterministic.
        $graph = ParitySuite::load()->graph('0001-stripe-customer-fake');
        $lane = $this->app->make(LaneRegistry::class)->get('php');

        $first = $lane->run($graph->schema);
        $second = $lane->run($graph->schema);

        $this->assertSame(
            json_encode($first->outputs),
            json_encode($second->outputs),
            'the PHP lane is not deterministic — parity between lanes cannot mean anything yet',
        );
    }

    public function test_the_outcome_carries_the_run_log(): void
    {
        // The executor emits `stripe customer_create cus_… (fake)`. A run whose
        // log is empty is indistinguishable from one that skipped the node.
        $graph = ParitySuite::load()->graph('0001-stripe-customer-fake');

        $outcome = $this->app->make(LaneRegistry::class)->get('php')->run($graph->schema);

        $this->assertNotEmpty($outcome->logs);
        $this->assertStringContainsString('customer_create', implode("\n", array_column($outcome->logs, 'message')));
    }

    public function test_a_broken_graph_fails_with_a_reason_rather_than_throwing(): void
    {
        // A lane reports; it does not explode. An unknown kind is the most likely
        // shape — a graph saved against a connector this host has not installed.
        $lane = $this->app->make(LaneRegistry::class)->get('php');

        $outcome = $lane->run([
            'graph' => [
                'nodes' => [['id' => 'x', 'kind' => 'nope_not_a_kind', 'config' => [], 'position' => ['x' => 0, 'y' => 0]]],
                'edges' => [],
            ],
        ]);

        $this->assertFalse($outcome->ok);
        $this->assertNotNull($outcome->error);
    }
}
