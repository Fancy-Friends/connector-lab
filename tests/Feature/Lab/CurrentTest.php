<?php

namespace Tests\Feature\Lab;

use App\Lab\ConnectorIndex;
use App\Lab\Currency;
use App\Lab\InstalledPackages;
use Tests\TestCase;

/**
 * Every connector package is installed at the version the index names.
 *
 * Two packages per provider: the -php package RUNS its nodes on this host and
 * the -ui package DRAWS them in the editor. A lab behind the index is dogfooding
 * a release nobody is shipping any more, and it must say so by name.
 */
class CurrentTest extends TestCase
{
    private function installed(): InstalledPackages
    {
        return InstalledPackages::fromLocks(base_path('composer.lock'), base_path('package-lock.json'));
    }

    public function test_every_connector_package_is_installed_at_the_version_the_index_names(): void
    {
        $index = ConnectorIndex::fromSnapshot();
        $report = Currency::check($index, $this->installed());

        $this->assertSame([], $report->problems, "the lab is not current with the index:\n  ".implode("\n  ", $report->problems));
        // The denominator, so "nothing is behind" cannot mean "nothing was checked".
        $this->assertSame(count($index->providers()) * 2, $report->checked);
        $this->assertGreaterThan(0, $report->checked);
    }

    public function test_negative_control_one_package_a_release_behind_fails_naming_it(): void
    {
        $index = ConnectorIndex::fromSnapshot();
        $victim = array_values($index->providers())[0]['packages']['php']['name'];

        $report = Currency::check($index, $this->installed()->with($victim, '0.0.1'));

        $this->assertCount(1, $report->problems, implode(' | ', $report->problems));
        $this->assertStringContainsString($victim, $report->problems[0]);
        $this->assertStringContainsString('0.0.1', $report->problems[0]);
    }

    public function test_a_connector_package_that_is_not_installed_at_all_fails_naming_it(): void
    {
        $index = ConnectorIndex::fromSnapshot();
        $victim = array_values($index->providers())[0]['packages']['ui']['name'];

        $report = Currency::check($index, $this->installed()->without($victim));

        $this->assertCount(1, $report->problems, implode(' | ', $report->problems));
        $this->assertStringContainsString($victim, $report->problems[0]);
        $this->assertStringContainsString('not installed', $report->problems[0]);
    }
}
