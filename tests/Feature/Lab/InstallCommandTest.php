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

    public function test_it_installs_all_four_packages_of_every_provider(): void
    {
        // A provider ships FOUR packages and the lab has four lanes to feed. The
        // -ui package draws a node and cannot run it; the -js package is the Node
        // lane's executor and `fancy-<slug>` is the Python lane's. Installing
        // only ui + php gives a lab that renders three lanes and can run one —
        // and the two that cannot run would be reported as skips, which is how
        // "nobody checked" comes to read as "checked, fine".
        $this->assertSame(0, Artisan::call('lab:install', ['--dry-run' => true]));
        $output = Artisan::output();

        foreach (ConnectorIndex::fromSnapshot()->providers() as $provider) {
            $js = $provider['packages']['js'];
            $py = $provider['packages']['py'];
            $this->assertStringContainsString("{$js['name']}@{$js['version']}", $output, "npm is not asked for {$js['name']} — the Node lane cannot run its nodes");
            $this->assertStringContainsString("{$py['name']}=={$py['version']}", $output, "pip is not asked for {$py['name']} — the Python lane cannot run its nodes");
        }
    }

    public function test_the_ui_package_is_asked_for_before_its_js_twin(): void
    {
        // `<slug>-js` peer-depends on `<slug>-ui` at a minor range. Order matters
        // on a publish; in one `npm install` it is npm's problem, but the command
        // is read by people and the order it prints teaches the rule.
        $this->assertSame(0, Artisan::call('lab:install', ['--dry-run' => true]));
        $output = Artisan::output();

        $this->assertLessThan(
            strpos($output, '@particle-academy/stripe-js@'),
            strpos($output, '@particle-academy/stripe-ui@'),
            'the js package is named before its ui twin',
        );
    }
}
