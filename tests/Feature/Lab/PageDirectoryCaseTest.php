<?php

namespace Tests\Feature\Lab;

use Tests\TestCase;

/**
 * Inertia looks for pages in a directory that exists with EXACTLY that case.
 *
 * The starter kit keeps its pages in `resources/js/Pages`; Inertia's default is
 * `resources/js/pages`. On Windows and macOS that is one directory, so every
 * page assertion passed locally — and on Linux CI the same suite failed with
 * "Inertia page component file [Catalogue] does not exist". The kit's own tests
 * never assert a component, which is why it had never been seen.
 *
 * `is_dir()` cannot catch it: it answers true for the wrong case on the very
 * filesystems where the bug hides. So the name is compared against what the
 * parent directory actually lists.
 */
class PageDirectoryCaseTest extends TestCase
{
    public function test_every_inertia_page_path_exists_with_exactly_that_case(): void
    {
        $paths = config('inertia.pages.paths');
        $this->assertNotEmpty($paths, 'Inertia has no page paths configured');

        foreach ($paths as $path) {
            $listed = scandir(dirname($path)) ?: [];
            $this->assertContains(
                basename($path),
                $listed,
                "{$path} does not exist with exactly that case (the parent lists: ".implode(', ', array_diff($listed, ['.', '..'])).') — on Linux it does not exist at all',
            );
        }
    }
}
