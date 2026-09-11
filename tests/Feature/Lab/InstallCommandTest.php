<?php

namespace Tests\Feature\Lab;

use App\Lab\ConnectorIndex;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * `lab:install` pins every connector package to the version the index names.
 *
 * Derived from the index, never typed: a provider that ships is installed the
 * next time this runs, with no edit to the lab. Checked in --dry-run, which
 * prints the two commands instead of running them.
 */
class InstallCommandTest extends TestCase
{
    public function test_dry_run_names_every_index_package_at_its_exact_version(): void
    {
        $this->assertSame(0, Artisan::call('lab:install', ['--dry-run' => true]));
        $output = Artisan::output();

        $named = 0;
        foreach (ConnectorIndex::fromSnapshot()->providers() as $provider) {
            $php = $provider['packages']['php'];
            $ui = $provider['packages']['ui'];
            $this->assertStringContainsString("{$php['name']}:{$php['version']}", $output, "composer is not asked for {$php['name']} at {$php['version']}");
            $this->assertStringContainsString("{$ui['name']}@{$ui['version']}", $output, "npm is not asked for {$ui['name']} at {$ui['version']}");
            $named += 2;
        }

        $this->assertGreaterThan(0, $named, 'the index named no packages — this checked nothing');
        // Exact pins: a range would let the next install drift off the index.
        $this->assertStringContainsString('--save-exact', $output);
    }
}
