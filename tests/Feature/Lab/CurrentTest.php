<?php

namespace Tests\Feature\Lab;

use App\Lab\ConnectorIndex;
use App\Lab\Currency;
use App\Lab\InstalledPackages;
use Tests\TestCase;

/**
 * The lab is never BEHIND the connector index — and may be ahead of it.
 *
 * Two packages per provider: the -php package RUNS its nodes on this host and
 * the -ui package DRAWS them in the editor.
 *
 * It was "installed == index" until 2026-09-11, when the index itself turned
 * out to be the stale thing: the public endpoint still named versions from
 * before the flow executors shipped, so a lab that matched it exactly could not
 * run a single node. Being behind is still a failure — that is the alarm this
 * test exists for. Being AHEAD is reported, loudly, as a finding about the
 * INDEX, because a host reading it today installs what the lab has moved past.
 */
class CurrentTest extends TestCase
{
    private function installed(): InstalledPackages
    {
        return InstalledPackages::fromLocks(base_path('composer.lock'), base_path('package-lock.json'));
    }

    public function test_no_connector_package_is_behind_the_index(): void
    {
        $index = ConnectorIndex::fromSnapshot();
        $report = Currency::check($index, $this->installed());

        $this->assertSame([], $report->problems, "the lab is behind the index:\n  ".implode("\n  ", $report->problems));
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
        $this->assertStringContainsString('behind', $report->problems[0]);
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

    public function test_a_lab_ahead_of_the_index_is_reported_as_the_index_being_stale(): void
    {
        // Not a failure, and not silence either: a host reading that index today
        // installs a version this lab has already moved past.
        $index = ConnectorIndex::fromSnapshot();
        $package = array_values($index->providers())[0]['packages']['php']['name'];

        $report = Currency::check($index, $this->installed()->with($package, '99.0.0'));

        $this->assertSame([], $report->problems, 'being ahead of the index was treated as a failure');
        $row = current(array_filter($report->rows, static fn (array $r): bool => $r['package'] === $package));
        $this->assertTrue($row['ahead'], "{$package} is ahead of the index and the row does not say so");
        $this->assertContains($package, array_column($report->indexBehind, 'package'));
    }
}
