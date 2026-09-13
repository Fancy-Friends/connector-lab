<?php

namespace Tests\Feature\Lab;

use App\Lab\Lanes\LaneRegistry;
use App\Lab\Overseer\Catalogue;
use App\Lab\Overseer\KindSchemas;
use App\Lab\Overseer\Overseer;
use App\Lab\Overseer\Spec;
use App\Models\OverseerProposal;
use FancyFlow\Laravel\FancyFlowManager;
use FancyFlow\Laravel\Models\Workflow;
use FancyFlow\Laravel\Models\WorkflowRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Overseer: it designs test workflows, and it stops there.
 *
 * The constraint that shapes every test below is PROPOSE-ONLY. An agent that can
 * both design a test and enact it has no reviewable step, and in a lab whose
 * whole output is a verdict about somebody else's API, the reviewable step is the
 * product. So the Overseer writes proposals; a person accepts one; accepting is
 * what creates the flow.
 */
class OverseerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_proposes_a_graph_for_every_connector_kind_the_spec_names(): void
    {
        $spec = Spec::coverEverything();

        $batch = $this->app->make(Overseer::class)->propose($spec);

        $this->assertNotEmpty($batch->proposals);
        $proposed = OverseerProposal::pluck('title')->all();
        $this->assertSame(count($proposed), count(array_unique($proposed)), 'two proposals share a title');

        // Every ACTION kind is either PROPOSED or REFUSED WITH A REASON, and never
        // simply absent. A trigger is not proposable this way — it is started by the
        // provider, not by us — and pretending otherwise would produce graphs that
        // can never run.
        $refusedKinds = array_merge(...array_map(
            static fn (array $entry): array => $entry['covers'],
            $batch->refused,
        )) ?: [];

        foreach (Catalogue::actionKinds() as $kind) {
            $accounted = OverseerProposal::query()->whereJsonContains('covers', $kind)->exists()
                || in_array($kind, $refusedKinds, true);

            $this->assertTrue($accounted, "{$kind} is neither proposed nor refused — it vanished");
        }
    }

    public function test_a_refusal_carries_the_reason_and_does_not_abort_the_batch(): void
    {
        // One stubborn connector must not cost coverage of the others. Square wants
        // `amount` as a positive integer in the smallest currency unit, which a
        // synthetic config does not satisfy — that is a finding about the connector's
        // config surface, not a reason to design nothing.
        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything());

        $this->assertGreaterThan(20, count($batch->proposals), 'a refusal aborted the batch');

        foreach ($batch->refused as $entry) {
            $this->assertNotSame('', trim($entry['why']), "{$entry['title']} was refused with no reason");
            $this->assertNotEmpty($entry['covers']);
        }
    }

    public function test_nothing_refused_is_stored(): void
    {
        // The guard's whole point: a proposal that cannot run must not be sitting in
        // the list looking reviewable.
        //
        // The count assertion is what stops this passing VACUOUSLY. It did: once the
        // planner learned to fill a quantity field, nothing was refused, the loop
        // body stopped executing, and the test made no assertions at all — PHPUnit
        // flagged it risky and it would otherwise have read as a guard still being
        // checked. Stored + refused must account for every design, whichever is
        // empty.
        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything());

        $this->assertSame(
            count(Catalogue::actionKinds()),
            count($batch->proposals) + count($batch->refused),
            'a design went missing: it was neither stored nor refused',
        );

        foreach ($batch->refused as $entry) {
            $this->assertFalse(
                OverseerProposal::query()->where('title', $entry['title'])->exists(),
                "{$entry['title']} was refused and stored anyway",
            );
        }
    }

    public function test_every_proposed_graph_imports_on_this_host(): void
    {
        // A proposal nobody can run is not a proposal. The Overseer reads the same
        // registry a run resolves against, so a graph it emits must import
        // STRICTLY — the check a human reviewer would otherwise have to do by hand
        // for every one of 28.
        $overseer = $this->app->make(Overseer::class);
        $batch = $overseer->propose(Spec::coverEverything());

        foreach ($batch->proposals as $proposal) {
            $imported = $this->app->make(FancyFlowManager::class)->import($proposal->graph, lenient: false);
            $this->assertTrue($imported->ok, "{$proposal->title}: ".implode('; ', array_map(
                static fn ($issue): string => $issue->message,
                $imported->errors(),
            )));
        }
    }

    public function test_every_proposed_connector_node_runs_in_fake_mode(): void
    {
        // The Overseer must never propose a graph that reaches a real provider.
        // It designs tests; a test that charges a card is not a test, and `fake` is
        // the only mode where that is impossible rather than merely unlikely.
        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything());

        foreach ($batch->proposals as $proposal) {
            foreach ($proposal->graph['graph']['nodes'] as $node) {
                if (! Catalogue::isConnectorKind($node['kind'])) {
                    continue;
                }
                $this->assertSame('fake', $node['config']['mode'] ?? null, "{$proposal->title} would reach a real provider");
            }
        }
    }

    public function test_every_proposed_graph_actually_runs(): void
    {
        // The defect this test exists for, and the one no static check could see:
        // 25 proposals once carried only `mode: fake`, imported cleanly, and the
        // first one anybody pressed Run on died on `playlist_item_insert:
        // "playlistId" is required`. Importing is not running.
        //
        // A connector's required config is validated by the CONNECTOR, not by the
        // kind schema, so the only way to know a proposal works is to run it — which
        // in fake mode reaches no network and costs milliseconds.
        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything());
        $lane = $this->app->make(LaneRegistry::class)->get('php');

        $broken = [];
        foreach ($batch->proposals as $proposal) {
            $outcome = $lane->run($proposal->graph);
            if (! $outcome->ok) {
                $broken[] = "{$proposal->title}: {$outcome->error}";
            }
        }

        $this->assertSame([], $broken, implode("\n", $broken));
    }

    public function test_a_proposal_fills_every_required_field_not_just_the_mode(): void
    {
        $schemas = $this->app->make(KindSchemas::class);
        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything());

        $checked = 0;
        foreach ($batch->proposals as $proposal) {
            foreach ($proposal->graph['graph']['nodes'] as $node) {
                if (! Catalogue::isConnectorKind($node['kind'])) {
                    continue;
                }
                foreach ($schemas->fieldsFor($node['kind']) as $field) {
                    if (! ($field['required'] ?? false)) {
                        continue;
                    }
                    $this->assertArrayHasKey(
                        $field['key'],
                        $node['config'],
                        "{$proposal->title} leaves the required `{$field['key']}` unset",
                    );
                    $checked++;
                }
            }
        }

        $this->assertGreaterThan(0, $checked, 'no connector declared a required field — this checked nothing');
    }

    public function test_a_select_field_is_filled_with_one_of_its_own_options(): void
    {
        // An authored example string would satisfy "required" and fail the
        // provider's own validation — the same defect one level in.
        $schemas = $this->app->make(KindSchemas::class);
        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything());

        foreach ($batch->proposals as $proposal) {
            foreach ($proposal->graph['graph']['nodes'] as $node) {
                if (! Catalogue::isConnectorKind($node['kind'])) {
                    continue;
                }
                foreach ($schemas->fieldsFor($node['kind']) as $field) {
                    if (($field['type'] ?? '') !== 'select' || ($field['options'] ?? []) === []) {
                        continue;
                    }
                    if (! array_key_exists($field['key'], $node['config'])) {
                        continue;
                    }
                    $this->assertContains(
                        $node['config'][$field['key']],
                        $field['options'],
                        "{$proposal->title} sets `{$field['key']}` to a value the field does not offer",
                    );
                }
            }
        }
    }

    public function test_the_spec_is_frozen_by_digest(): void
    {
        $spec = Spec::coverEverything();
        $batch = $this->app->make(Overseer::class)->propose($spec);

        $this->assertSame($spec->digest(), $batch->proposals[0]->spec_digest);
        // The same brief twice gives the same digest; a different brief does not.
        $this->assertSame($spec->digest(), Spec::coverEverything()->digest());
        $this->assertNotSame($spec->digest(), Spec::coverEverything()->only(['@particle-academy/stripe_customer'])->digest());
    }

    public function test_the_overseer_cannot_create_a_flow(): void
    {
        // The propose-only boundary, asserted rather than trusted to a docblock.
        $this->app->make(Overseer::class)->propose(Spec::coverEverything());

        $this->assertSame(0, Workflow::count(), 'the Overseer created a flow — it is supposed to propose one');
    }

    public function test_the_overseer_cannot_dispatch_a_run(): void
    {
        $this->app->make(Overseer::class)->propose(Spec::coverEverything());

        $this->assertSame(0, WorkflowRun::count(), 'the Overseer started a run');
    }

    public function test_accepting_a_proposal_is_what_creates_the_flow(): void
    {
        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything());
        $proposal = $batch->proposals[0];

        $this->post("/overseer/proposals/{$proposal->id}/accept")->assertRedirect();

        $proposal->refresh();
        $this->assertSame('accepted', $proposal->status);
        $this->assertNotNull($proposal->workflow_id);
        $this->assertSame($proposal->graph, Workflow::find($proposal->workflow_id)->schema);
    }

    public function test_rejecting_a_proposal_records_the_reason(): void
    {
        // A rejection with no reason is indistinguishable from one nobody has
        // looked at, and the difference is the whole review.
        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything());
        $proposal = $batch->proposals[0];

        $this->post("/overseer/proposals/{$proposal->id}/reject", ['reason' => 'covered by the parity suite already'])
            ->assertRedirect();

        $proposal->refresh();
        $this->assertSame('rejected', $proposal->status);
        $this->assertSame('covered by the parity suite already', $proposal->decided_reason);
    }

    public function test_a_rejection_without_a_reason_is_refused(): void
    {
        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything());

        $this->post("/overseer/proposals/{$batch->proposals[0]->id}/reject", ['reason' => ''])
            ->assertSessionHasErrors('reason');
    }

    public function test_a_narrow_brief_does_not_read_as_full_coverage(): void
    {
        // The trap this field exists to close, and the first version walked into
        // it: with only an "asked for but not proposed" gap, a one-connector brief
        // reports NO gaps while exercising one connector out of twenty-eight.
        $batch = $this->app->make(Overseer::class)->propose(
            Spec::coverEverything()->only(['@particle-academy/stripe_customer']),
        );

        // Nothing the brief asked for is missing — the planner did its job.
        $this->assertSame([], $batch->uncovered);

        // And the batch still says, out loud, what it does not touch.
        $this->assertNotEmpty($batch->outsideBrief);
        $this->assertNotContains('@particle-academy/stripe_customer', $batch->outsideBrief);
        $this->assertContains('@particle-academy/stripe_payment_intent', $batch->outsideBrief);
    }

    public function test_a_full_brief_leaves_nothing_outside_it_that_was_not_refused(): void
    {
        // The good direction, so the field above cannot pass by always being full.
        // `outsideBrief` and `refused` account for the same kinds here: a refused
        // proposal is not stored, so its kind is legitimately uncovered — and the
        // reason is on the record next to it.
        $batch = $this->app->make(Overseer::class)->propose(Spec::coverEverything());

        $refusedKinds = array_merge(...array_map(
            static fn (array $entry): array => $entry['covers'],
            $batch->refused,
        )) ?: [];

        $this->assertSame([], array_values(array_diff($batch->outsideBrief, $refusedKinds)),
            'kinds are uncovered and nothing says why');
    }

    public function test_a_brief_naming_a_kind_this_host_lacks_is_intersected_not_trusted(): void
    {
        // Otherwise the proposal could not import and the REVIEWER would be the one
        // to find out.
        $batch = $this->app->make(Overseer::class)->propose(
            Spec::coverEverything()->only(['@particle-academy/stripe_customer', 'not_a_kind_any_host_has']),
        );

        $this->assertCount(1, $batch->proposals);
        $this->assertSame([], $batch->uncovered, 'a kind this host lacks was reported as a planner failure');
    }

    public function test_the_describe_tools_are_read_only_and_state_their_cost(): void
    {
        // Every tool the planner may use is free and cannot change anything. A
        // planner that could write would be a planner whose proposals are not the
        // only thing it produced.
        // The invariant is FREE and READ-ONLY, not a name prefix: the lab's own
        // four are `describe_*`, and the six adopted from fancy-flow-mcp keep the
        // names that package gave them (`list_node_kinds`, `export_workflow`, …).
        // A name is not evidence either way; FlowMcpToolsTest counts rows.
        foreach (Catalogue::tools() as $name => $tool) {
            $this->assertSame('free', $tool['cost'], "{$name} does not state a free cost");
            $this->assertTrue($tool['readOnly'], "{$name} is not declared read-only");
        }
        $this->assertCount(10, Catalogue::tools());
    }

    public function test_the_page_lists_proposals(): void
    {
        $this->app->make(Overseer::class)->propose(Spec::coverEverything());

        $this->get('/overseer')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('overseer/Index')->has('proposals'));
    }

    public function test_a_decided_proposal_stays_on_the_page_past_the_open_proposal_cut(): void
    {
        // Every planning pass adds its proposals and nothing retires the earlier
        // ones, so open proposals outgrow any page cut. A proposal somebody has
        // JUST rejected sorts after every open one, and behind a single cut it
        // vanished from the page without trace — the browser suite found it on
        // the day's third pass, with 243 open proposals against a cut of 200.
        $row = fn (string $status): array => [
            'batch' => 'b', 'planner' => 'coverage', 'spec' => [], 'spec_digest' => 'd',
            'title' => 't', 'rationale' => 'r', 'graph' => [], 'graph_digest' => 'g', 'covers' => [],
            'status' => $status,
        ];
        for ($i = 0; $i < 205; $i++) {
            OverseerProposal::create($row(OverseerProposal::PROPOSED));
        }
        $rejected = OverseerProposal::create($row(OverseerProposal::REJECTED) + ['decided_reason' => 'covered already', 'decided_at' => now()]);

        $this->get('/overseer')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where(
                'proposals',
                fn ($proposals) => collect($proposals)->contains(fn (array $p): bool => $p['id'] === $rejected->id && $p['reason'] === 'covered already'),
            ));
    }
}
