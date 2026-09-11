<?php

/*
|--------------------------------------------------------------------------
| Only what the lab changes — the rest is inertia-laravel's default
|--------------------------------------------------------------------------
|
| Laravel merges a package's config under the app's one key at a time, so
| this file replaces `pages` and nothing else.
|
| The starter kit keeps its pages in `resources/js/Pages` (see the
| `./Pages/**` glob in resources/js/app.tsx). Inertia's default is
| `resources/js/pages`. On Windows and macOS those are one directory; on Linux
| they are not, so every `->component(...)` assertion passed locally and failed
| in CI. tests/Feature/Lab/PageDirectoryCaseTest.php compares the exact case,
| so the difference shows on every platform.
|
*/

return [

    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [
            resource_path('js/Pages'),
        ],
        'extensions' => ['js', 'jsx', 'svelte', 'ts', 'tsx', 'vue'],
    ],

];
