<?php

namespace Tests\Feature\Lab;

use App\Lab\Overseer\Catalogue;
use App\Lab\Overseer\DescribeTools;
use FancyFlow\Laravel\Models\Workflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Prism\Harness\Modes\ModeRegistry;
use Prism\Harness\Tools\ToolRegistry;
use Tests\TestCase;

/**
 * The six read-only `fancy-flow-mcp` tools, offered to the planning model.
 *
 * Fancy's advice, verified: drive `fancy-flow-mcp` rather than a hand-rolled
 * catalogue, filter to what the package DECLARES read-only, and withhold
 * `run_workflow` and `delete_workflow` above all — for a connector lab, the
 * first is the difference between a planner sketching a graph and a planner
 * firing real calls at Stripe.
 *
 * Wrapped in-process through Prism's own `Tool::make(\Laravel\Mcp\Server\Tool)`
 * adapter. The filter is derived from `#[IsReadOnly]`, never from a list of
 * names, so a write tool that arrives in a later version without the attribute
 * is simply never offered.
 */
class FlowMcpToolsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> the package's read-only tools, by its own declaration */
    private const READ_ONLY = [
        'describe_node_kind', 'export_workflow', 'get_workflow',
        'list_node_kinds', 'list_workflows', 'validate_workflow',
    ];

    public function test_the_catalogue_offers_exactly_the_read_only_flow_tools_and_none_that_write(): void
    {
        $tools = Catalogue::tools();

        foreach (self::READ_ONLY as $name) {
            $this->assertArrayHasKey($name, $tools, "{$name} is read-only by the package's declaration and not offered");
            $this->assertSame('free', $tools[$name]['cost']);
            $this->assertTrue($tools[$name]['readOnly']);
            $this->assertNotSame('', trim($tools[$name]['describes']), "{$name} has no description — the model would not know when to use it");
        }

        foreach (['run_workflow', 'delete_workflow', 'create_workflow', 'add_node', 'connect_nodes', 'configure_node', 'import_workflow', 'remove_node', 'remove_edge'] as $name) {
            $this->assertArrayNotHasKey($name, $tools, "{$name} WRITES and must never reach the planner");
        }
    }

    public function test_the_plan_mode_and_the_registry_carry_the_same_ten_names(): void
    {
        // The invariant Prism could not ship on a wildcard: an explicit list gives
        // the test something to compare against, and this is the drift it
        // catches — a tool in the catalogue and not the mode, or the reverse, or
        // declared and never registered.
        $mode = $this->app->make(ModeRegistry::class)->resolve('plan');
        $registry = $this->app->make(ToolRegistry::class);

        $this->assertSame(array_keys(Catalogue::tools()), $mode->tools);
        $this->assertCount(count(Catalogue::tools()), $registry->resolve($mode->tools));
        $this->assertCount(10, $mode->tools, 'four describe_* tools and six read-only flow tools');
    }

    public function test_describe_node_kind_answers_through_prisms_adapter_in_process(): void
    {
        // The whole seam, end to end: a laravel/mcp tool, wrapped by Prism, invoked
        // the way a model would invoke it, answering about a connector kind this
        // host registered. No transport, no server process.
        $tool = collect(DescribeTools::all())->firstWhere(fn ($t) => $t->name() === 'describe_node_kind');
        $this->assertNotNull($tool, 'describe_node_kind is not among the offered tools');

        $answer = (string) $tool->handle(kind: '@particle-academy/stripe_customer');

        $this->assertJson($answer);
        $this->assertStringContainsString('stripe_customer', $answer);
    }

    public function test_list_node_kinds_sees_the_connectors_this_host_installed(): void
    {
        $tool = collect(DescribeTools::all())->firstWhere(fn ($t) => $t->name() === 'list_node_kinds');

        $answer = (string) $tool->handle();

        $this->assertJson($answer);
        $this->assertStringContainsString('stripe_customer', $answer);
        $this->assertStringContainsString('youtube_playlist_item', $answer);
    }

    public function test_the_flow_tools_change_nothing_either(): void
    {
        // Read-only by attribute is still a declaration. Counted.
        $before = Workflow::count();

        foreach (DescribeTools::all() as $tool) {
            if (! in_array($tool->name(), self::READ_ONLY, true)) {
                continue;
            }
            match ($tool->name()) {
                'describe_node_kind' => $tool->handle(kind: '@particle-academy/stripe_customer'),
                'get_workflow', 'export_workflow', 'validate_workflow' => $tool->handle(id: 'no-such-draft'),
                default => $tool->handle(),
            };
        }

        $this->assertSame($before, Workflow::count());
    }
}
