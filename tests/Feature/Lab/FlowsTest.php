<?php

namespace Tests\Feature\Lab;

use App\Lab\Parity\ParitySuite;
use FancyFlow\Laravel\Jobs\AdvanceWorkflowJob;
use FancyFlow\Laravel\Models\Workflow;
use FancyFlow\Laravel\Models\WorkflowRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The automation surface: flows, the editor, and a run.
 *
 * The flows live in the ENGINE's own `fancy_flow_workflows` table and nowhere
 * else. A second store beside it would be two places holding one fact — and the
 * lab exists to dogfood the engine, so a flow kept in a lab-owned table would be
 * testing code we wrote here rather than the code we ship.
 */
class FlowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_index_lists_flows(): void
    {
        $flow = $this->aFlow();

        $this->get('/flows')
            ->assertOk()
            ->assertSee($flow->name);
    }

    public function test_the_index_is_honest_about_having_none(): void
    {
        // An empty list and a broken page look identical to somebody who has not
        // read the code, so the page has an empty state that says which.
        //
        // Asserted on the PROPS, not the HTML: Inertia server-renders the payload
        // and React renders the words, so `assertSee('No flows yet')` passed or
        // failed on where the string happened to live rather than on whether the
        // page works. The words themselves are checked in the browser pass, which
        // is the only place they are real.
        $this->get('/flows')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('flows/Index')->where('flows', []));
    }

    public function test_a_flow_can_be_created_from_a_parity_graph(): void
    {
        // Seeding from the parity suite is the point: the graph the lanes compare
        // is the same graph a person opens in the editor, so a defect in one is
        // visible in the other.
        $this->post('/flows', ['from' => '0001-stripe-customer-fake'])->assertRedirect();

        $flow = Workflow::latest('id')->first();

        $this->assertNotNull($flow);
        $this->assertSame('Stripe customer (fake)', $flow->name);
        $this->assertCount(3, $flow->schema['graph']['nodes']);
    }

    public function test_a_flow_can_be_created_empty(): void
    {
        $this->post('/flows', ['name' => 'From scratch'])->assertRedirect();

        $flow = Workflow::latest('id')->first();

        $this->assertSame('From scratch', $flow->name);
        $this->assertSame([], $flow->schema['graph']['nodes']);
        // A version, because both the TypeScript and Python engines refuse a
        // document without one — see ImportStrictnessTest.
        $this->assertSame(1, $flow->schema['version']);
    }

    public function test_the_editor_page_carries_the_graph_and_the_installed_kinds(): void
    {
        $flow = $this->aFlow();

        $this->get("/flows/{$flow->id}")
            ->assertOk()
            ->assertSee('stripe_customer', false);
    }

    public function test_saving_a_graph_bumps_the_stored_version(): void
    {
        // The engine versions a workflow, so an edit is not a silent overwrite of
        // the document a run may still be referring to.
        $flow = $this->aFlow();
        $before = $flow->version;

        $graph = $flow->schema;
        $graph['graph']['nodes'][0]['label'] = 'Renamed';

        $this->put("/flows/{$flow->id}", ['schema' => $graph])->assertRedirect();

        $flow->refresh();
        $this->assertSame('Renamed', $flow->schema['graph']['nodes'][0]['label']);
        $this->assertGreaterThan($before, $flow->version);
    }

    public function test_a_graph_the_engines_would_refuse_is_not_saved(): void
    {
        // Refused HERE, where a person can see why, rather than at the next run.
        // A stored graph that cannot import is a flow that looks fine in a list
        // and fails whenever anybody triggers it.
        $flow = $this->aFlow();

        $this->put("/flows/{$flow->id}", ['schema' => [
            'version' => 1,
            'graph' => ['nodes' => [['id' => 'x', 'kind' => 'no_such_kind', 'config' => [], 'position' => ['x' => 0, 'y' => 0]]], 'edges' => []],
        ]])->assertSessionHasErrors('schema');

        $this->assertSame($flow->schema, $flow->fresh()->schema, 'a refused graph must leave the stored one untouched');
    }

    public function test_running_a_flow_queues_a_durable_run(): void
    {
        // QUEUED, not run inline. A durable run is the whole reason the engine's
        // persistence is on: a worker killed mid-run resumes from the last
        // completed node instead of re-charging a card.
        Queue::fake();
        $flow = $this->aFlow();

        $this->post("/flows/{$flow->id}/runs")->assertRedirect();

        $run = WorkflowRun::latest('id')->first();
        $this->assertNotNull($run);
        $this->assertSame($flow->id, $run->workflow_id);
        $this->assertSame(WorkflowRun::PENDING, $run->status);
        // AdvanceWorkflowJob, not RunWorkflowJob: the lab runs the `per_node`
        // queue driver, where each node is its own job so a killed worker loses at
        // most the node in flight. `RunWorkflowJob::enqueue()` picks by driver, and
        // asserting the wrong one is asserting the config rather than the wiring.
        Queue::assertPushed(AdvanceWorkflowJob::class);
    }

    public function test_a_run_page_shows_what_each_node_produced(): void
    {
        $flow = $this->aFlow();
        $run = WorkflowRun::create([
            'run_key' => 'run_test',
            'workflow_id' => $flow->id,
            'status' => WorkflowRun::COMPLETED,
            'schema' => $flow->schema,
            'outputs' => ['out' => ['mode' => 'fake', 'data' => ['id' => 'cus_fake_abaeeb55ae4a']]],
        ]);

        $this->get("/runs/{$run->id}")
            ->assertOk()
            ->assertSee('cus_fake_abaeeb55ae4a', false);
    }

    public function test_the_run_index_lists_runs_newest_first(): void
    {
        $flow = $this->aFlow();
        foreach (['run_a', 'run_b'] as $key) {
            WorkflowRun::create(['run_key' => $key, 'workflow_id' => $flow->id, 'status' => WorkflowRun::COMPLETED, 'schema' => $flow->schema]);
        }

        $response = $this->get('/runs')->assertOk();

        $body = $response->getContent();
        $this->assertLessThan(strpos($body, 'run_a'), strpos($body, 'run_b'), 'runs are not newest first');
    }

    private function aFlow(): Workflow
    {
        $schema = ParitySuite::load()->graph('0001-stripe-customer-fake')->schema;

        return Workflow::create(['name' => $schema['name'], 'schema' => $schema, 'version' => 1]);
    }
}
