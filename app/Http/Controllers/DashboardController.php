<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Lab\ConnectorIndex;
use App\Lab\LabSummary;
use App\Lab\RiggingDocs;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The lab's front page: where things stand, and a way into every feature.
 *
 * Every link here must resolve — LabShellTest follows each one — because a
 * dashboard pointing at a 404 is worse than no card at all.
 */
final class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $summary = LabSummary::build();
        $rigging = RiggingDocs::index();
        $snapshot = ConnectorIndex::snapshotPath();

        return Inertia::render('Dashboard', [
            'totals' => $summary['totals'],
            'problems' => $summary['report']->problems,
            'index' => [
                'url' => config('lab.index_url'),
                'snapshotAt' => date(DATE_ATOM, (int) filemtime($snapshot)),
            ],
            'docs' => [
                'connectors' => $summary['totals']['providers'],
                'rigging' => count($rigging['documents']),
                'riggingCommit' => $rigging['commit'],
            ],
            'features' => [
                [
                    'title' => 'Catalogue',
                    'href' => '/catalogue',
                    'summary' => 'Every provider and node kind the connector index lists, and whether the lab runs the version it names.',
                ],
                [
                    'title' => 'Docs Library',
                    'href' => '/docs',
                    'summary' => 'Each connector\'s README as its installed package ships it, and the rigging behind them — rendered here.',
                ],
            ],
            'rigging' => array_map(
                static fn (array $d): array => ['title' => $d['title'], 'href' => "/docs/rigging/{$d['name']}"],
                $rigging['documents'],
            ),
            'runtime' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'database' => config('database.default'),
                'queue' => config('queue.default'),
                'cache' => config('cache.default'),
                'mail' => config('mail.default'),
            ],
        ]);
    }
}
