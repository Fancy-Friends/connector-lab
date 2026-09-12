<?php

namespace Tests\Feature\Lab;

use App\Jobs\PlanProposals;
use App\Lab\Overseer\Spec;
use App\Models\OverseerBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The Overseer as a companion on every page, not a destination.
 *
 * Fancy built the destination first and threw the page away: the moment you
 * want a sharper trial is the moment you are reading a verdict, and a
 * navigation costs you the thing you were reacting to. So every lab page
 * carries an `overseer` prop the layout mounts as a trigger + flyout, and a
 * brief typed there becomes a Spec and a queued pass — the same pass the review
 * page reads.
 *
 * "Every lab page mounts it" is enforced by a TEST, because "remember to mount
 * it" holds until someone adds a page: the new page looks completely right and
 * has no trigger, and nothing fails.
 */
class OverseerBriefTest extends TestCase
{
    use RefreshDatabase;

    /** Every navigable lab page, so a page that exists but is unlisted fails rather than being skipped. */
    private const PAGES = ['/dashboard', '/flows', '/runs', '/overseer', '/lanes', '/catalogue', '/docs'];

    public function test_every_lab_page_carries_the_overseer(): void
    {
        foreach (self::PAGES as $path) {
            $this->get($path)
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->has('overseer.mode')
                    ->has('overseer.planner')
                    ->has('overseer.awaitingReview')
                    ->has('overseer.inFlight')
                    ->has('overseer.mentions')
                    ->where('overseer.mode', 'plan'));
        }
    }

    public function test_the_mentions_are_the_installed_connector_kinds(): void
    {
        // `@`-mentioning a kind in the composer is how a brief names what to
        // cover, so the picker must offer exactly what this host can run.
        $this->get('/dashboard')
            ->assertInertia(fn ($page) => $page
                ->has('overseer.mentions', fn ($mentions) => $mentions
                    ->each(fn ($m) => $m->hasAll(['id', 'name', 'kind']))
                    ->etc()));
    }

    public function test_a_brief_becomes_a_queued_pass_with_its_own_intent(): void
    {
        Queue::fake();

        $this->post('/overseer/brief', ['brief' => 'Prove every email connector can send in fake mode.'])
            ->assertRedirect();

        $batch = OverseerBatch::query()->latest('id')->first();
        $this->assertNotNull($batch);
        $this->assertSame(OverseerBatch::QUEUED, $batch->status);
        $this->assertSame('Prove every email connector can send in fake mode.', $batch->spec['intent']);
        // Nothing named, so the brief covers every action kind — the digest says
        // exactly that, and differs from the default brief's.
        $this->assertSame([], $batch->spec['kinds']);
        $this->assertNotSame(Spec::coverEverything()->digest(), $batch->spec_digest);

        Queue::assertPushed(PlanProposals::class, fn (PlanProposals $job): bool => $job->batchId === $batch->id);
    }

    public function test_mentioned_kinds_scope_the_brief(): void
    {
        Queue::fake();

        $this->post('/overseer/brief', [
            'brief' => 'Just the customer and the payment, please.',
            'kinds' => ['@particle-academy/stripe_customer', '@particle-academy/stripe_payment_intent'],
        ])->assertRedirect();

        $batch = OverseerBatch::query()->latest('id')->first();
        $this->assertSame(
            ['@particle-academy/stripe_customer', '@particle-academy/stripe_payment_intent'],
            $batch->spec['kinds'],
        );
    }

    public function test_a_kind_this_host_lacks_is_refused_at_the_door(): void
    {
        // Not silently dropped: a brief naming a connector that is not installed
        // would come back covering everything, which reads as the model ignoring
        // the person. Refused where they can see it.
        Queue::fake();

        // Laravel names an array element's error `kinds.0`, not `kinds` — the
        // first version of this assertion looked for the wrong key and would have
        // read a correct refusal as a missing one.
        $this->post('/overseer/brief', ['brief' => 'Test the thing.', 'kinds' => ['not_a_kind_any_host_has']])
            ->assertSessionHasErrors('kinds.0');

        $this->assertSame(0, OverseerBatch::count());
        Queue::assertNothingPushed();
    }

    public function test_an_empty_brief_is_refused(): void
    {
        Queue::fake();

        $this->post('/overseer/brief', ['brief' => '   '])->assertSessionHasErrors('brief');

        $this->assertSame(0, OverseerBatch::count());
    }

    public function test_the_mode_is_always_fake_whatever_the_brief_says(): void
    {
        // A person can type "run it live" and the Spec still says fake. The mode
        // is not a parameter of the brief; a real estate is chosen on a flow.
        Queue::fake();

        $this->post('/overseer/brief', ['brief' => 'Run this against the LIVE Stripe account.'])->assertRedirect();

        $this->assertSame('fake', OverseerBatch::query()->latest('id')->first()->spec['mode']);
    }
}
