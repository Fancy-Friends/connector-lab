<?php

declare(strict_types=1);

namespace App\Lab;

/**
 * The lab's headline numbers, computed once for every page that shows them.
 *
 * The dashboard and the catalogue both report how many providers and kinds are
 * current. Two computations of one number is how the two pages come to
 * disagree, so they share this.
 */
final class LabSummary
{
    /**
     * @return array{index: ConnectorIndex, report: CurrencyReport, totals: array{providers: int, kinds: int, currentProviders: int, currentKinds: int}, currentByService: array<string, bool>}
     */
    public static function build(): array
    {
        $index = ConnectorIndex::fromSnapshot();
        $report = Currency::check($index, InstalledPackages::fromLocks(base_path('composer.lock'), base_path('package-lock.json')));

        $currentByService = [];
        foreach ($report->rows as $row) {
            $currentByService[$row['service']] = ($currentByService[$row['service']] ?? true) && $row['current'];
        }

        $providers = $index->providers();
        $currentKinds = 0;
        foreach ($providers as $service => $provider) {
            if ($currentByService[$service] ?? false) {
                $currentKinds += count($provider['kinds']);
            }
        }

        return [
            'index' => $index,
            'report' => $report,
            'currentByService' => $currentByService,
            'totals' => [
                'providers' => count($providers),
                'kinds' => count($index->items),
                'currentProviders' => count(array_filter($currentByService)),
                'currentKinds' => $currentKinds,
            ],
        ];
    }
}
