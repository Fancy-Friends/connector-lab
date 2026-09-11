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

];
