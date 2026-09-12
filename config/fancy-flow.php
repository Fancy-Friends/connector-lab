<?php

/*
|--------------------------------------------------------------------------
| Only what the lab changes — the rest is fancy-flow-php's own defaults
|--------------------------------------------------------------------------
|
| Laravel merges a package's config under the app's one key at a time, so this
| file replaces `discover` and nothing else.
|
| Every connector package ships its node executors in
| packages/php/src/Flow, each carrying its kind in a #[FlowNode] attribute.
| Pointing discovery at those directories is the whole wiring: the engine
| registers the kind and binds the executor in one pass, so a kind can never
| appear in the editor without something to run it.
|
| Derived from what is INSTALLED, so a connector added to composer.json is
| wired by the next boot — the lab never names a provider.
|
*/

return [

    'discover' => glob(base_path('vendor/particle-academy/*-php/packages/php/src/Flow')) ?: [],

    /*
    |--------------------------------------------------------------------------
    | Persistence — the engine's own workflow + run tables
    |--------------------------------------------------------------------------
    |
    | ON, and the lab keeps NO flow store of its own. A second `flows` table
    | beside `fancy_flow_workflows` would be two places holding one fact, which
    | is this estate's most reliable defect shape — and the lab exists to
    | dogfood the engine, so storing workflows anywhere else would be testing
    | the thing we wrote instead of the thing we ship.
    |
    | It also turns on what a Zapier clone actually needs: durable runs through
    | `FancyFlow::dispatch()`, per-node checkpoints, and a run a worker can
    | resume after being killed.
    |
    */
    'persistence' => [
        'enabled' => true,
    ],

];
