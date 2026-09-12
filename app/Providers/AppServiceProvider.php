<?php

namespace App\Providers;

use App\Lab\Lanes\LaneRegistry;
use App\Lab\Lanes\NodeLane;
use App\Lab\Lanes\PhpLane;
use App\Lab\Lanes\PythonLane;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
