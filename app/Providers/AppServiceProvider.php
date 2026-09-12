<?php

namespace App\Providers;

use App\Lab\Lanes\LaneRegistry;
use App\Lab\Lanes\NodeLane;
use App\Lab\Lanes\PhpLane;
use App\Lab\Lanes\PythonLane;
use App\Lab\Overseer\CoveragePlanner;
use App\Lab\Overseer\KindSchemas;
use App\Lab\Overseer\Planner;
use FancyFlow\Laravel\FancyFlowManager;
use Illuminate\Support\ServiceProvider;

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

        // The Overseer's planner, bound in ONE place.
        //
        // `CoveragePlanner` is deterministic and needs no model. An LLM-backed
        // planner replaces this binding and nothing else: every guard — propose
        // only, fake mode, strict import, the frozen spec — lives in the Overseer
        // and applies to whatever is bound here, so a planner that can argue
        // cannot argue its way past them.
        $this->app->bind(Planner::class, CoveragePlanner::class);

        // Generated data, loaded once: what each kind REQUIRES configured, which
        // only the TypeScript `-ui` packages know.
        $this->app->singleton(KindSchemas::class, fn (): KindSchemas => KindSchemas::load());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
