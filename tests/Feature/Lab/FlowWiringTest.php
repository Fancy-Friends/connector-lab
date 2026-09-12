<?php

namespace Tests\Feature\Lab;

use App\Lab\ConnectorIndex;
use FancyFlow\ExecutorRegistry;
use FancyFlow\NodeKindRegistry;
use FancyFlow\Schema\FlowNode;
use Tests\TestCase;

/**
 * Every connector kind is registered on this host AND has an executor bound.
 *
 * A kind registered without an executor is the failure mode the whole of Phase 1
 * existed to remove: it lists in the editor, an author wires it into a flow, and
 * the run dies at that node. So both halves are asserted, for every kind the
 * index lists, through the app's own registries — the ones a run resolves
 * against, not a copy built for the test.
 */
class FlowWiringTest extends TestCase
{
    public function test_every_indexed_kind_is_registered_with_an_executor(): void
    {
        $kinds = $this->app->make(NodeKindRegistry::class);
        $executors = $this->app->make(ExecutorRegistry::class);

        $missing = [];
        $unbound = [];
        $expected = 0;

        foreach (ConnectorIndex::fromSnapshot()->items as $item) {
            $expected++;
            if (! $kinds->has($item['kind'])) {
                $missing[] = $item['kind'];

                continue;
            }
            if ($executors->resolveFor(new FlowNode(id: 'probe', type: $item['kind'])) === null) {
                $unbound[] = $item['kind'];
            }
        }

        $this->assertSame([], $missing, 'kinds the index lists that this host does not know');
        $this->assertSame([], $unbound, 'kinds registered with no executor — they list in the editor and fail at run time');
        $this->assertGreaterThan(0, $expected);
    }

    public function test_a_kind_resolves_by_its_short_alias_too(): void
    {
        // A graph saved with `stripe_payment_intent` must find the same executor
        // as one saved with the canonical id.
        $executors = $this->app->make(ExecutorRegistry::class);

        $checked = 0;
        foreach (ConnectorIndex::fromSnapshot()->items as $item) {
            foreach ($item['aliases'] ?? [] as $alias) {
                $this->assertNotNull(
                    $executors->resolveFor(new FlowNode(id: 'probe', type: $alias)),
                    "{$alias} resolves to no executor",
                );
                $checked++;
            }
        }

        $this->assertGreaterThan(0, $checked, 'no kind declared an alias — this checked nothing');
    }

    public function test_the_engines_own_kinds_are_there_as_well(): void
    {
        // The lab builds workflows, not only connector calls: a flow needs a
        // trigger, a branch, a transform and an output around the connectors.
        $kinds = $this->app->make(NodeKindRegistry::class);

        foreach (['@particle-academy/manual_trigger', '@particle-academy/branch', '@particle-academy/transform', '@particle-academy/output'] as $kind) {
            $this->assertTrue($kinds->has($kind), "the engine's {$kind} is not registered");
        }
    }
}
