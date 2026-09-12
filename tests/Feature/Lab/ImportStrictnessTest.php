<?php

namespace Tests\Feature\Lab;

use App\Lab\Lanes\LaneRegistry;
use FancyFlow\Laravel\FancyFlowManager;
use Tests\TestCase;

/**
 * A graph one engine accepts and another refuses is not one graph.
 *
 * `FancyFlow::run()` imports with `lenient: true` — its `toGraph()` does, for
 * every caller — while the TypeScript twin's `importWorkflow()` defaults to
 * STRICT. So the same document behaves differently depending on which language
 * the host is written in, and the lab found it the only way it could be found:
 * by handing one file to two engines.
 *
 * The lab therefore imports STRICTLY on every lane. A parity run whose lanes
 * disagree about whether the graph is even valid is comparing two different
 * questions.
 */
class ImportStrictnessTest extends TestCase
{
    public function test_the_php_lane_refuses_a_graph_with_no_schema_version(): void
    {
        // The TS engine refuses this outright: "Unsupported workflow schema
        // version: undefined (expected 1)". A lenient PHP host runs it happily,
        // so a graph authored without a version works in a Laravel app and fails
        // in the browser editor that is supposed to be editing it.
        $outcome = $this->app->make(LaneRegistry::class)->get('php')->run([
            'graph' => [
                'nodes' => [['id' => 'a', 'kind' => '@particle-academy/manual_trigger', 'config' => [], 'position' => ['x' => 0, 'y' => 0]]],
                'edges' => [],
            ],
        ]);

        $this->assertFalse($outcome->ok, 'the PHP lane accepted a document the TypeScript engine refuses');
        $this->assertStringContainsString('version', (string) $outcome->error);
    }

    public function test_the_php_lane_refuses_a_kind_this_host_has_not_installed(): void
    {
        // The severe half. Lenient import rewrites an unknown kind to a `custom`
        // placeholder, so a host missing a connector does not fail — it runs the
        // graph WITHOUT that node and reports success. In a lab whose purpose is
        // to prove a connector works, a run that skipped the connector and went
        // green is the worst available outcome.
        $outcome = $this->app->make(LaneRegistry::class)->get('php')->run([
            'version' => 1,
            'graph' => [
                'nodes' => [['id' => 'a', 'kind' => 'not_a_kind_any_host_has', 'config' => [], 'position' => ['x' => 0, 'y' => 0]]],
                'edges' => [],
            ],
        ]);

        $this->assertFalse($outcome->ok);
        $this->assertStringContainsString('not_a_kind_any_host_has', (string) $outcome->error);
    }

    public function test_the_engines_leniency_is_what_makes_this_necessary(): void
    {
        // The finding itself, pinned so it cannot quietly change under us. If a
        // future fancy-flow-php makes `run()` strict, this test fails and the
        // lane's explicit import becomes redundant rather than load-bearing —
        // which is a thing worth being told.
        $manager = $this->app->make(FancyFlowManager::class);

        $lenient = $manager->import([
            'version' => 1,
            'graph' => [
                'nodes' => [['id' => 'a', 'kind' => 'not_a_kind_any_host_has', 'config' => [], 'position' => ['x' => 0, 'y' => 0]]],
                'edges' => [],
            ],
        ], lenient: true);

        $this->assertTrue($lenient->ok, 'lenient import no longer accepts an unknown kind — the lane can stop compensating');
        $this->assertNotEmpty($lenient->issues, 'it accepted an unknown kind AND said nothing');
    }
}
