<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Lab\ConnectorIndex;
use App\Lab\Currency;
use App\Lab\InstalledPackages;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every connector the index lists, and whether the lab is current with it.
 *
 * Built entirely from the index snapshot and the lockfiles — no provider is
 * named anywhere in the lab's code. A provider that ships appears here the
 * moment the index carries it and the lab installs it.
 */
final class CatalogueController extends Controller
{
    public function __invoke(): Response
    {
        $index = ConnectorIndex::fromSnapshot();
        $report = Currency::check($index, InstalledPackages::fromLocks(base_path('composer.lock'), base_path('package-lock.json')));

        $rows = [];
        foreach ($report->rows as $row) {
            $rows[$row['package']] = $row;
        }

        $providers = [];
        foreach ($index->providers() as $provider) {
            $packages = [];
            foreach (['php', 'ui'] as $slot) {
                $name = $provider['packages'][$slot]['name'];
                $packages[] = [
                    'slot' => $slot,
                    'name' => $name,
                    'version' => $rows[$name]['want'],
                    'installed' => $rows[$name]['have'],
                    'current' => $rows[$name]['current'],
                ];
            }

            $providers[] = [
                'service' => $provider['service'],
                'title' => $provider['title'],
                'domain' => $provider['domain'],
                'packages' => $packages,
                'kinds' => $provider['kinds'],
                'current' => array_all($packages, static fn (array $p): bool => $p['current']),
            ];
        }

        $currentProviders = array_values(array_filter($providers, static fn (array $p): bool => $p['current']));

        return Inertia::render('Catalogue', [
            'providers' => $providers,
            'totals' => [
                'providers' => count($providers),
                'kinds' => count($index->items),
                'currentProviders' => count($currentProviders),
                'currentKinds' => array_sum(array_map(static fn (array $p): int => count($p['kinds']), $currentProviders)),
            ],
            'index' => [
                'url' => config('lab.index_url'),
                'snapshotAt' => date(DATE_ATOM, (int) filemtime(ConnectorIndex::snapshotPath())),
            ],
            'problems' => $report->problems,
        ]);
    }
}
