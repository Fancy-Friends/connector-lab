<?php

namespace Tests\Feature\Lab;

use App\Jobs\PlanProposals;
use App\Lab\Overseer\Overseer;
use App\Lab\Overseer\Planner;
use App\Lab\Overseer\Spec;
use App\Models\OverseerBatch;
use App\Models\OverseerProposal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Prism\Harness\Exceptions\SessionLocked;
use RuntimeException;
use Tests\TestCase;

/**
 * A planning pass is QUEUED, and its result is a ROW.
 *
 * Prism's lab was taken down this morning by running an agent turn inside a web
 * request: one broad question held the only PHP worker for minutes and every
 * other visitor got an empty body. The coverage planner already runs 28 graphs
 * per pass, and a model-backed one is slower. So the request creates a batch row
 * and dispatches; the page reads the row.
 *
 * The row also replaces a flash. The refusals a pass reports are the interesting
 * half of it, and a flash shows them once and loses them on reload.
 */
class OverseerQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_designing_is_queued_not_run_in_the_request(): void
    {
        Queue::fake();

        $this->post('/overseer/plan')->assertRedirect();

        $batch = OverseerBatch::query()->latest('id')->first();
        $this->assertNotNull($batch, 'no batch row was created');
        $this->assertSame(OverseerBatch::QUEUED, $batch->status);
        $this->assertSame(Spec::coverEverything()->digest(), $batch->spec_digest);
        // NOTHING was proposed in the request. If the planner ran inline this
        // would be 25, and the request would have taken the worker for it.
        $this->assertSame(0, OverseerProposal::count());

        Queue::assertPushed(PlanProposals::class, fn (PlanProposals $job): bool => $job->batchId === $batch->id);
    }

    public function test_the_job_fills_the_batch_and_settles_it(): void
    {
        $batch = $this->aQueuedBatch();

        (new PlanProposals($batch->id))->handle($this->app->make(Overseer::class));

        $batch->refresh();
        $this->assertSame(OverseerBatch::DONE, $batch->status);
        $this->assertNotNull($batch->started_at);
        $this->assertNotNull($batch->finished_at);
        $this->assertGreaterThan(20, $batch->proposals()->count());
        // The gaps live on the row now. Arrays, possibly empty — never null,
        // because null would read as "not computed" and empty as "no gaps".
        $this->assertIsArray($batch->uncovered);
        $this->assertIsArray($batch->outside_brief);
        $this->assertIsArray($batch->refused);
    }

    public function test_a_planner_that_throws_marks_the_batch_failed_with_its_reason(): void
    {
        // A pass that died is a different fact from a pass that found nothing,
        // and the queue's exit code is not where anybody looks.
        $this->app->bind(Planner::class, fn () => new class implements Planner
        {
            public function name(): string
            {
                return 'broken';
            }

            public function plan(Spec $spec, OverseerBatch $batch): array
            {
                throw new RuntimeException('the model is on fire');
            }
        });

        $batch = $this->aQueuedBatch();

        (new PlanProposals($batch->id))->handle($this->app->make(Overseer::class));

        $batch->refresh();
        $this->assertSame(OverseerBatch::FAILED, $batch->status);
        $this->assertStringContainsString('the model is on fire', (string) $batch->error);
        $this->assertNotNull($batch->finished_at);
    }

    public function test_a_settled_batch_is_not_run_twice(): void
    {
        // A redelivered job must not re-plan a batch that already has proposals:
        // the second pass would double every one of them.
        $batch = $this->aQueuedBatch();
        $overseer = $this->app->make(Overseer::class);

        (new PlanProposals($batch->id))->handle($overseer);
        $count = OverseerProposal::count();

        (new PlanProposals($batch->id))->handle($overseer);

        $this->assertSame($count, OverseerProposal::count(), 'a done batch was planned again');
    }

    public function test_the_page_reads_the_batch_from_the_row_not_a_flash(): void
    {
        $batch = $this->aQueuedBatch();
        (new PlanProposals($batch->id))->handle($this->app->make(Overseer::class));

        // A fresh GET, no session carried over — what a reload is.
        $this->get('/overseer')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('overseer/Index')
                ->has('batches', 1)
                ->where('batches.0.status', OverseerBatch::DONE)
                ->where('batches.0.key', $batch->key)
                ->has('batches.0.refused')
                ->has('batches.0.outsideBrief'));
    }

    public function test_a_queued_batch_is_shown_as_queued(): void
    {
        // The middle states are the reason this is a row at all.
        $batch = $this->aQueuedBatch();

        $this->get('/overseer')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('batches.0.status', OverseerBatch::QUEUED)
                ->where('batches.0.key', $batch->key));
    }

    public function test_a_locked_session_means_someone_else_has_the_turn_not_that_it_died(): void
    {
        // The harness throws SessionLocked at once (`lock_wait: 0`) when a
        // redelivered job finds another worker mid-turn on the same batch. That
        // is not a failure of the pass — the other worker will settle the row —
        // and marking it FAILED here would clobber a `done` that is minutes away.
        $this->app->bind(Planner::class, fn () => new class implements Planner
        {
            public function name(): string
            {
                return 'contended';
            }

            public function plan(Spec $spec, OverseerBatch $batch): array
            {
                throw SessionLocked::forKey("overseer:{$batch->key}", 0);
            }
        });

        $batch = $this->aQueuedBatch();

        (new PlanProposals($batch->id))->handle($this->app->make(Overseer::class));

        $batch->refresh();
        $this->assertSame(OverseerBatch::RUNNING, $batch->status, 'a contended pass was recorded as dead');
        $this->assertNull($batch->error);
        $this->assertSame(0, OverseerProposal::count());
    }

    public function test_a_replanned_unsettled_batch_replaces_its_stale_proposals(): void
    {
        // A worker killed mid-pass leaves the row RUNNING with a partial set of
        // proposals. After the lock TTL a redelivery re-plans it — which is the
        // right recovery — and without this it would APPEND a second full set to
        // the half that survived. A pass owns its rows.
        $batch = $this->aQueuedBatch();
        $batch->update(['status' => OverseerBatch::RUNNING]);
        foreach (['stale one', 'stale two'] as $title) {
            OverseerProposal::create([
                'batch' => $batch->key, 'planner' => 'coverage', 'spec' => $batch->spec, 'spec_digest' => $batch->spec_digest,
                'title' => $title, 'rationale' => 'left by a killed worker', 'graph' => ['version' => 1, 'graph' => ['nodes' => [], 'edges' => []]],
                'graph_digest' => str_repeat('0', 64), 'covers' => [],
            ]);
        }

        (new PlanProposals($batch->id))->handle($this->app->make(Overseer::class));

        $batch->refresh();
        $this->assertSame(OverseerBatch::DONE, $batch->status);
        $this->assertSame(0, OverseerProposal::query()->where('title', 'like', 'stale%')->count(), 'stale proposals survived the re-plan');
        $this->assertSame($batch->proposals()->count(), OverseerProposal::count(), 'proposals exist outside the batch that planned them');
    }

    private function aQueuedBatch(): OverseerBatch
    {
        $spec = Spec::coverEverything();

        return OverseerBatch::create([
            'key' => (string) Str::ulid(),
            'planner' => $this->app->make(Planner::class)->name(),
            'spec' => $spec->toArray(),
            'spec_digest' => $spec->digest(),
        ]);
    }
}
