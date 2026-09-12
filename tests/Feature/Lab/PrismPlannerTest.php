<?php

namespace Tests\Feature\Lab;

use App\Lab\Overseer\Catalogue;
use App\Lab\Overseer\DescribeTools;
use App\Lab\Overseer\Overseer;
use App\Lab\Overseer\Planner;
use App\Lab\Overseer\PrismPlanner;
use App\Lab\Overseer\Spec;
use App\Models\OverseerBatch;
use App\Models\OverseerProposal;
use FancyFlow\Laravel\Models\Workflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Prism\Harness\Modes\ModeRegistry;
use Prism\Harness\Tools\ToolRegistry;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\TextResponseFake;
use RuntimeException;
use Tests\TestCase;

/**
 * The model-backed planner, on the Prism harness.
 *
 * Nothing here reaches a model: `Prism::fake()` deals the reply. What the tests
 * pin is the SHAPE — which tools the model may see, that none of them creates
 * anything, that a reply becomes proposals or is refused out loud, and that the
 * Overseer's guards apply to this planner exactly as they apply to the
 * deterministic one. A planner that can argue is bound through the same seam
 * and cannot argue its way past them.
 */
class PrismPlannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_plan_mode_offers_only_the_describe_tools_and_nothing_that_creates(): void
    {
        // The harness treats a mode's tool list as a CEILING a caller can narrow
        // and never widen. So propose-only holds at the harness too: absence of
        // any creating tool here is a second, independent guard beside the
        // Overseer's own — and two independent guards is the right number for
        // "a proposal that could reach a real provider".
        $mode = $this->app->make(ModeRegistry::class)->resolve('plan');

        $this->assertSame(array_keys(Catalogue::tools()), $mode->tools, 'the plan mode offers tools the catalogue does not declare');
        // Not a name prefix — the six adopted from fancy-flow-mcp keep their own
        // names. The assertion that matters is that nothing offered can ACT: no
        // tool that creates a flow here, and none of the package's nine writes.
        foreach (['run_workflow', 'delete_workflow', 'create_workflow', 'import_workflow', 'add_node', 'connect_nodes', 'configure_node', 'remove_node', 'remove_edge', 'create_flow', 'accept_proposal'] as $write) {
            $this->assertNotContains($write, $mode->tools, "{$write} is offered to the planner — it can act");
        }
        $this->assertSame([], $mode->requiresApproval, 'nothing should need approval — nothing offered can act');
        $this->assertNotSame('', trim($mode->systemPrompt));
        $this->assertStringContainsString('A workflow completing is not a connector working', $mode->systemPrompt);
    }

    public function test_the_describe_tools_are_registered_with_the_harness_and_answer_json(): void
    {
        $registry = $this->app->make(ToolRegistry::class);
        $resolved = $registry->resolve(array_keys(Catalogue::tools()));

        $this->assertCount(count(Catalogue::tools()), $resolved, 'a declared tool did not resolve — the model would be told it exists and never be given it');

        // The lab's own four. The six adopted from fancy-flow-mcp take their own
        // arguments and are exercised, argument by argument, in FlowMcpToolsTest.
        $own = ['describe_connectors', 'describe_kind', 'describe_goldens', 'describe_lanes'];
        $seen = 0;
        foreach (DescribeTools::all() as $tool) {
            if (! in_array($tool->name(), $own, true)) {
                continue;
            }
            $answer = $tool->name() === 'describe_kind'
                ? $tool->handle('@particle-academy/stripe_customer')
                : $tool->handle();

            $this->assertJson((string) $answer, "{$tool->name()} did not answer JSON");
            $seen++;
        }
        $this->assertSame(count($own), $seen, 'one of the lab\'s own tools is no longer offered');
    }

    public function test_describe_kind_carries_the_config_schema_php_cannot_see(): void
    {
        // The whole reason the schema crosses the language boundary: a model that
        // cannot see `required` fills `mode: fake` and nothing else, and every
        // proposal dies on the connector's own validation.
        $tool = collect(DescribeTools::all())->firstWhere(fn ($t) => $t->name() === 'describe_kind');
        $described = json_decode((string) $tool->handle('@particle-academy/stripe_customer'), true);

        $this->assertSame('@particle-academy/stripe_customer', $described['kind']);
        $this->assertNotEmpty($described['fields']);
        $this->assertContains('email', array_column($described['fields'], 'key'));
    }

    public function test_the_tools_change_nothing(): void
    {
        // Read-only, asserted by counting rows before and after — the catalogue
        // DECLARES them read-only, and a declaration is not evidence.
        $before = [OverseerProposal::count(), OverseerBatch::count(), Workflow::count()];

        foreach (DescribeTools::all() as $tool) {
            $tool->name() === 'describe_kind' ? $tool->handle('@particle-academy/stripe_customer') : $tool->handle();
        }

        $this->assertSame($before, [OverseerProposal::count(), OverseerBatch::count(), Workflow::count()]);
    }

    public function test_a_model_reply_becomes_proposals(): void
    {
        $fake = Prism::fake([TextResponseFake::make()->withText($this->goodReply())]);

        $proposals = $this->app->make(PrismPlanner::class)->plan(Spec::coverEverything()->only(['@particle-academy/stripe_customer']), $this->aBatch());

        $fake->assertCallCount(1);
        $this->assertCount(1, $proposals);
        $this->assertSame('Stripe — customer, designed by a model', $proposals[0]->title);
        $this->assertSame(['@particle-academy/stripe_customer'], $proposals[0]->covers);
        $this->assertSame('fake', $proposals[0]->graph['graph']['nodes'][1]['config']['mode']);
    }

    public function test_a_fenced_reply_is_read_through_the_fence(): void
    {
        // Models fence JSON in ``` more often than not, and a parser that refuses
        // the fence refuses most replies for a reason that is not the model's.
        Prism::fake([TextResponseFake::make()->withText("Here you go:\n```json\n".$this->goodReply()."\n```\n")]);

        $proposals = $this->app->make(PrismPlanner::class)->plan(Spec::coverEverything(), $this->aBatch());

        $this->assertCount(1, $proposals);
    }

    public function test_an_unparsable_reply_is_refused_out_loud(): void
    {
        // Not an empty list. An empty list from a model that answered prose would
        // settle the batch as "done, nothing proposed", which reads as a
        // considered answer. This is a failure and it must land as one.
        Prism::fake([TextResponseFake::make()->withText('I would suggest testing Stripe first, then Square.')]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/did not answer with the proposals JSON/');

        $this->app->make(PrismPlanner::class)->plan(Spec::coverEverything(), $this->aBatch());
    }

    public function test_the_overseers_guards_apply_to_the_model_planner(): void
    {
        // The seam is the point: a model that proposes a LIVE run is refused by
        // the same check that refuses one from a bug, and it lands on the batch
        // row as FAILED with the reason — loud, not corrected on the way past.
        Prism::fake([TextResponseFake::make()->withText(str_replace('"mode": "fake"', '"mode": "live"', $this->goodReply()))]);
        $this->app->bind(Planner::class, PrismPlanner::class);

        $this->app->make(Overseer::class)->propose(Spec::coverEverything()->only(['@particle-academy/stripe_customer']));

        $batch = OverseerBatch::query()->latest('id')->first();
        $this->assertSame(OverseerBatch::FAILED, $batch->status);
        $this->assertStringContainsString('mode "live"', (string) $batch->error);
        $this->assertSame(0, OverseerProposal::count(), 'a live-mode proposal was stored');
    }

    public function test_a_good_model_proposal_is_stored_through_the_overseer(): void
    {
        Prism::fake([TextResponseFake::make()->withText($this->goodReply())]);
        $this->app->bind(Planner::class, PrismPlanner::class);

        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything()->only(['@particle-academy/stripe_customer']));

        $this->assertCount(1, $batch->proposals);
        $this->assertSame('prism', $batch->planner);
        $this->assertSame([], $batch->refused);
    }

    private function aBatch(): OverseerBatch
    {
        $spec = Spec::coverEverything();

        return OverseerBatch::create([
            'key' => (string) Str::ulid(),
            'planner' => 'prism',
            'spec' => $spec->toArray(),
            'spec_digest' => $spec->digest(),
        ]);
    }

    /** A reply of the shape the planner asks for — one runnable Stripe graph. */
    private function goodReply(): string
    {
        return json_encode([
            'proposals' => [[
                'title' => 'Stripe — customer, designed by a model',
                'rationale' => 'Proves the customer node builds its request in fake mode. A workflow completing is not a connector working.',
                'covers' => ['@particle-academy/stripe_customer'],
                'graph' => [
                    'version' => 1,
                    'name' => 'Stripe — customer, designed by a model',
                    'graph' => [
                        'nodes' => [
                            ['id' => 'start', 'kind' => '@particle-academy/manual_trigger', 'label' => 'Run it', 'config' => [], 'position' => ['x' => 0, 'y' => 0]],
                            ['id' => 'subject', 'kind' => '@particle-academy/stripe_customer', 'label' => 'Customer', 'config' => ['mode' => 'fake', 'email' => 'ada@example.test', 'name' => 'Ada'], 'position' => ['x' => 280, 'y' => 0]],
                            ['id' => 'out', 'kind' => '@particle-academy/output', 'label' => 'Result', 'config' => [], 'position' => ['x' => 560, 'y' => 0]],
                        ],
                        'edges' => [
                            ['id' => 'e1', 'source' => 'start', 'target' => 'subject', 'sourceHandle' => 'out', 'targetHandle' => 'in'],
                            ['id' => 'e2', 'source' => 'subject', 'target' => 'out', 'sourceHandle' => 'out', 'targetHandle' => 'in'],
                        ],
                    ],
                ],
            ]],
        ], JSON_PRETTY_PRINT);
    }
}
