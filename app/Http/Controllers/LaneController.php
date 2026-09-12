<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Lab\Lanes\Lane;
use App\Lab\Lanes\LaneRegistry;
use App\Lab\Lanes\PendingParity;
use App\Lab\Lanes\PythonLane;
use App\Models\LaneRun;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The lanes — what each engine is, what version, and what it cannot do.
 *
 * The page leads with the lanes that CANNOT run and why, because that is the
 * fact a reader is most likely to get wrong: a lab showing three lanes and
 * quietly comparing two looks identical to one comparing three.
 */
final class LaneController extends Controller
{
    public function __construct(private readonly LaneRegistry $lanes) {}

    public function index(): Response
    {
        return Inertia::render('lanes/Index', [
            'lanes' => array_values(array_map(fn (Lane $lane): array => [
                'name' => $lane->name(),
                'language' => $lane->language(),
                'engine' => $lane->engine(),
                'version' => $lane->engineVersion(),
                'unavailable' => $lane->unavailable(),
                // What this lane could not LOAD, in its own words. A lane that can
                // run but has no connector executors is the state Python is in, and
                // it is invisible from `unavailable` alone.
                'notes' => $lane instanceof PythonLane ? $lane->notes() : [],
                // The DECLARED gap, if there is one. The same constant the parity
                // suite reads, so the page and the test cannot come to say different
                // things about whether a lane is proven.
                'pending' => PendingParity::LANES[$lane->name()] ?? null,
            ], $this->lanes->all())),
            'recent' => LaneRun::query()
                ->latest('id')
                ->limit(60)
                ->get()
                ->map(fn (LaneRun $row): array => [
                    'id' => $row->id,
                    'batch' => $row->batch,
                    'graph' => $row->graph,
                    'digest' => substr($row->graph_digest, 0, 12),
                    'lane' => $row->lane,
                    'version' => $row->engine_version,
                    'ok' => $row->ok,
                    'satisfiedGolden' => $row->satisfiedGolden(),
                    'goldenFailures' => $row->golden_failures ?? [],
                    'error' => $row->error,
                    'durationMs' => $row->duration_ms,
                    'at' => $row->created_at?->toIso8601String(),
                ])
                ->all(),
        ]);
    }
}
