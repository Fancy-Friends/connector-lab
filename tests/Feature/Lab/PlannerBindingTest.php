<?php

namespace Tests\Feature\Lab;

use App\Lab\Overseer\CoveragePlanner;
use App\Lab\Overseer\Planner;
use App\Lab\Overseer\PrismPlanner;
use Tests\TestCase;

/**
 * Which planner the Overseer gets is DECIDED by what is configured, not by a
 * switch of the lab's own.
 *
 * There was one (`LAB_PLANNER`), and the owner's question — "what is that and
 * why does it need to be set?" — is the whole argument against it: the Prism
 * harness already knows its provider (`HARNESS_PROVIDER`) and Prism already
 * knows that provider's key, so "is a model available" has an answer without
 * anybody being told to flip anything. A key present means the model planner;
 * no key means the deterministic one; and the page says which.
 */
class PlannerBindingTest extends TestCase
{
    public function test_with_the_harness_providers_key_present_the_model_planner_is_bound(): void
    {
        config(['prism-harness.agent.provider' => 'anthropic', 'prism.providers.anthropic.api_key' => 'sk-test-not-real']);

        $this->assertInstanceOf(PrismPlanner::class, $this->app->make(Planner::class));
    }

    public function test_with_no_key_the_deterministic_planner_is_bound(): void
    {
        config(['prism-harness.agent.provider' => 'anthropic', 'prism.providers.anthropic.api_key' => '']);

        $this->assertInstanceOf(CoveragePlanner::class, $this->app->make(Planner::class));
    }

    public function test_a_key_for_some_other_provider_does_not_count(): void
    {
        // The harness will call the provider it is configured for; a key for a
        // different one would bind a planner whose every pass fails.
        config(['prism-harness.agent.provider' => 'openai', 'prism.providers.anthropic.api_key' => 'sk-test-not-real', 'prism.providers.openai.api_key' => '']);

        $this->assertInstanceOf(CoveragePlanner::class, $this->app->make(Planner::class));
    }

    public function test_the_suite_itself_binds_the_deterministic_planner(): void
    {
        // No overrides: what every OTHER test gets. phpunit.xml blanks every
        // model key for exactly this reason — the first run after the binding
        // learned to choose found the developer's .env key and called the
        // provider for real from every Overseer test that had not bound its own
        // planner, for ten minutes, until it was killed. A test that reaches a
        // model must say so with Prism::fake or an explicit bind.
        $this->assertSame('', (string) config('prism.providers.'.config('prism-harness.agent.provider').'.api_key'), 'the test environment carries a model key');
        $this->assertInstanceOf(CoveragePlanner::class, $this->app->make(Planner::class));
    }

    public function test_the_page_names_the_planner_that_is_actually_bound(): void
    {
        config(['prism-harness.agent.provider' => 'anthropic', 'prism.providers.anthropic.api_key' => 'sk-test-not-real']);

        $this->get('/overseer')->assertOk()->assertInertia(fn ($page) => $page->where('overseer.planner', 'prism'));
    }
}
