<?php

namespace Tests\Feature\Lab;

use FancyFlow\Mcp\Support\FlowAuthoring;
use FancyFlow\Mcp\Tools\DeleteWorkflowTool;
use FancyFlow\Mcp\Tools\RunWorkflowTool;
use FancyFlow\NodeKindRegistry;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use ReflectionClass;
use Tests\TestCase;

/**
 * What `fancy-flow-mcp` offers a planning model — measured, not assumed.
 *
 * Two facts the Overseer's tool filter rests on, each pinned here so a package
 * upgrade that moves them fails a test rather than a review:
 *
 *  - which tools the package DECLARES read-only, via `#[IsReadOnly]`. The filter
 *    is derived from that attribute, never from a list of names, so a new write
 *    tool that arrives without the attribute is simply not offered;
 *  - whether a connector's PHP kind carries a `configSchema` through
 *    `describeKind()`. The PHP kind is runtime-only by the OWNER's decision
 *    (2026-09-11: "keep the PHP kind runtime-only") — ports, label, executor and
 *    no schema, because the authoring surface is the `-ui` package and the
 *    editor is React on every host. Fancy read `NodeKind::toArray()` and found
 *    the schema IS emitted when a kind registers one, so the question is
 *    whether ours does. This is the one call that settles it.
 */
class FlowMcpSurfaceTest extends TestCase
{
    /** The read-only surface, by the package's own declaration. */
    public function test_exactly_the_tools_marked_read_only_are_read_only(): void
    {
        $readOnly = [];
        $writes = [];

        foreach (glob(base_path('vendor/particle-academy/fancy-flow-mcp/src/Tools/*Tool.php')) ?: [] as $path) {
            $class = 'FancyFlow\Mcp\\Tools\\'.basename($path, '.php');
            if (! class_exists($class)) {
                continue;
            }
            $marked = (new ReflectionClass($class))->getAttributes(IsReadOnly::class) !== [];
            if ($marked) {
                $readOnly[] = $class;
            } else {
                $writes[] = $class;
            }
        }

        $this->assertGreaterThan(0, count($readOnly), 'no tool declares itself read-only — the filter would offer nothing');
        $this->assertGreaterThan(0, count($writes), 'every tool declares itself read-only — the attribute is not doing any work');

        // The two that must never reach a planner, whatever else changes: one
        // EXECUTES a graph and one DESTROYS one. For a connector lab, run_workflow
        // is the difference between a planner sketching a graph and a planner
        // firing real calls at Stripe.
        $this->assertContains(RunWorkflowTool::class, $writes, 'run_workflow is declared read-only — it executes a graph');
        $this->assertContains(DeleteWorkflowTool::class, $writes, 'delete_workflow is declared read-only — it destroys one');
    }

    /** Fancy's one call. */
    public function test_a_connector_php_kind_carries_no_config_schema_through_describe_kind(): void
    {
        $kinds = $this->app->make(NodeKindRegistry::class);
        $kind = $kinds->get('@particle-academy/stripe_customer');
        $this->assertNotNull($kind, 'stripe_customer is not registered on this host');

        $described = $this->app->make(FlowAuthoring::class)->describeKind($kind);

        $this->assertSame('@particle-academy/stripe_customer', $described['name'] ?? $described['id'] ?? null);

        // If this ever fails, the PHP kind has started carrying its schema — which
        // reopens the owner's runtime-only decision rather than being a bug to
        // fix here. `resources/connectors/kind-schemas.json` (generated from the
        // -ui packages) exists BECAUSE this is empty; the day it is not, that file
        // and `KindSchemas` can go and `describe_kind` can read the engine instead.
        $this->assertSame(
            [],
            $described['configSchema'] ?? [],
            'the PHP kind now carries a configSchema — the runtime-only decision has moved; retire kind-schemas.json',
        );
    }
}
