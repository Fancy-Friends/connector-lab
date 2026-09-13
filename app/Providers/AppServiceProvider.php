<?php

namespace App\Providers;

use App\Lab\Lanes\LaneRegistry;
use App\Lab\Lanes\NodeLane;
use App\Lab\Lanes\PhpLane;
use App\Lab\Lanes\PythonLane;
use App\Lab\Overseer\CoveragePlanner;
use App\Lab\Overseer\DescribeTools;
use App\Lab\Overseer\KindSchemas;
use App\Lab\Overseer\Planner;
use App\Lab\Overseer\PrismPlanner;
use FancyFlow\Laravel\FancyFlowManager;
use Illuminate\Support\ServiceProvider;
use Prism\Harness\Tools\ToolRegistry;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The lanes, declared in one place.
        //
        // The PHP lane runs on the container's own FancyFlowManager — the same
        // registries a request resolves against, so a kind the app has and the
        // lane has not is impossible by construction rather than by discipline.
        $this->app->singleton(LaneRegistry::class, fn ($app): LaneRegistry => new LaneRegistry([
            new PhpLane($app->make(FancyFlowManager::class)),
            new NodeLane,
            new PythonLane,
        ]));

        // The Overseer's planner, bound in ONE place — and DECIDED by what is
        // configured, not by a switch of the lab's own.
        //
        // `PrismPlanner` runs on the Prism harness, which already knows its
        // provider (`HARNESS_PROVIDER`), and Prism already knows that provider's
        // key. So "is a model available" has an answer without anybody being
        // told to flip anything: a key for the configured provider binds the
        // model planner; none binds `CoveragePlanner`, which is deterministic
        // and needs no model. (There was a `LAB_PLANNER` switch. The owner's
        // question — what is that and why does it need setting — was the whole
        // argument against it.) Nothing else changes between them: every guard
        // — propose only, fake mode, strict import, must actually run, the
        // frozen spec — lives in the Overseer and applies to whatever is bound
        // here, so a planner that can argue cannot argue its way past them.
        //
        // The provider checked here is the one the call goes to — Prism
        // confirmed the runtime resolves `$session->provider() ??
        // config('prism-harness.agent.provider')`, and the planner never calls
        // `usingProvider()`. If it ever does, check the session's provider
        // instead of the config default, or this binds a planner for a key the
        // call will not use.
        $this->app->bind(Planner::class, function ($app): Planner {
            $provider = (string) config('prism-harness.agent.provider', '');
            $key = (string) config("prism.providers.{$provider}.api_key", '');

            return $key !== '' ? $app->make(PrismPlanner::class) : $app->make(CoveragePlanner::class);
        });

        // Generated data, loaded once: what each kind REQUIRES configured, which
        // only the TypeScript `-ui` packages know.
        $this->app->singleton(KindSchemas::class, fn (): KindSchemas => KindSchemas::load());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The Overseer's read-only tools, offered to the harness by name. The
        // `plan` mode in config/prism-harness.php lists the same four names as
        // its ceiling; a test asserts both equal Catalogue::tools().
        $this->app->make(ToolRegistry::class)->registerMany(DescribeTools::all());
    }
}
