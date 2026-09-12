<?php

namespace Tests;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Every test gets a migrated database, the moment it touches one.
     *
     * Every page now carries the Overseer as a shared prop, and that prop counts
     * proposals and batches — so any test that renders a page needs the tables,
     * whether or not the test is "about" the database. Four page tests found
     * that out at once. Declaring it here rather than per class is the same
     * discipline as mounting the companion in the layout: "remember to add
     * RefreshDatabase" holds until someone adds a test.
     *
     * LAZILY, so a test that never touches the database pays nothing.
     */
    use LazilyRefreshDatabase;
}
