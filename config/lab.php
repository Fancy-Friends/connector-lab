<?php

return [

    /*
    |--------------------------------------------------------------------------
    | The connector index
    |--------------------------------------------------------------------------
    |
    | The PUBLIC index — the file a real host reads to learn which connector
    | packages exist and at which version. Never a private copy: the lab
    | dogfoods what ships, so a stale or wrong public index is a FINDING here,
    | not something to route around.
    |
    | `php artisan lab:index:pull` refreshes resources/connectors/index.json
    | from it. Everything else reads that committed snapshot, so the test suite
    | and CI need no network and no secret.
    |
    */

    'index_url' => env('LAB_INDEX_URL', 'https://ui.particle.academy/r/connectors/index.json'),

    /*
    |--------------------------------------------------------------------------
    | The Overseer's planner
    |--------------------------------------------------------------------------
    |
    | `coverage` is deterministic and needs no model: one runnable workflow per
    | connector action, derived from the index. `prism` runs on the Prism
    | harness and answers the questions coverage cannot — a flow across two
    | providers, a graph shaped to reproduce a reported failure. Both are bound
    | through the same seam under the same guards, so switching changes what is
    | PROPOSED and nothing about what is allowed.
    |
    | `prism` needs the harness configured (config/prism-harness.php — provider
    | and model come from HARNESS_PROVIDER / HARNESS_MODEL) and Prism's standard
    | key for that provider, e.g. ANTHROPIC_API_KEY. Neither is invented here.
    |
    */

    'planner' => env('LAB_PLANNER', 'coverage'),

];
