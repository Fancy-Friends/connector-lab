<?php

declare(strict_types=1);

namespace App\Lab\Lanes;

/**
 * Lanes whose parity is KNOWN to be unproven, each with why and what closes it.
 *
 * Not a skip list. A skip makes a lane invisible; this makes it visible with a
 * reason, and the test that reads it fails in BOTH directions:
 *
 *  - a lane fails that is NOT declared here → a real regression, red as it should
 *    be;
 *  - a lane declared here STARTS working → also red, because the declaration is
 *    now a lie and somebody must delete it deliberately.
 *
 * The second direction is the point. A permanently red suite trains people to
 * read past red, and a permanently red suite that goes green on its own and stays
 * red in the report is worse. This is the `NOT_CARRIED` classification pattern
 * from the envelope's own rules: the decision is on the record rather than an
 * oversight, and a stale entry is a failure rather than a comment.
 */
final class PendingParity
{
    /**
     * @var array<string, array{why: string, closedBy: string, decidedOn: string}>
     */
    public const LANES = [
        'python' => [
            'why' => 'All 23 `fancy-<slug>` packages declare no `fancy_flow.nodes` entry point, so no connector '
                .'node can run. The engine is fine: fancy-flow 0.19.0 installs, discovers, imports strictly and '
                .'runs. Weaver emitted the PHP executors in Phase 1 and never the Python twins.',
            'closedBy' => 'The real `fancy-connector-core` Python package, then the emitted `flow.py` modules — '
                .'.ai/plans/fancy-connector-core-py.md. The owner chose that order over growing '
                .'`template/embed/py/` to get the lane running sooner, because PHP leads and the other '
                .'languages build off its patterns.',
            'decidedOn' => '2026-09-11',
        ],
    ];

    public static function isPending(string $lane): bool
    {
        return isset(self::LANES[$lane]);
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::LANES);
    }

    public static function reasonFor(string $lane): ?string
    {
        return self::LANES[$lane]['why'] ?? null;
    }
}
