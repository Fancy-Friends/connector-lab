<?php

declare(strict_types=1);

namespace App\Lab;

/**
 * Is the lab running at least what the connector index names?
 *
 * Two packages per provider: the -php package RUNS its nodes on this host, the
 * -ui package DRAWS them in the editor.
 *
 * BEHIND is a failure, and each one is named — "the lab is behind" is not
 * something anyone can act on; "stripe-php is at 0.3.1 and the index names
 * 0.3.3" is.
 *
 * AHEAD is allowed, and reported. The public index turned out to be the stale
 * thing on 2026-09-11: it still named versions from before the flow executors
 * shipped, so a lab pinned exactly to it could not run a node. Matching it
 * exactly would have meant dogfooding a release nobody can use, and saying
 * nothing about the index being wrong. So the lab may lead, and says by how
 * much — that list is a finding about the INDEX, for whoever publishes it.
 */
final class Currency
{
    private const SLOTS = ['php', 'ui'];

    public static function check(ConnectorIndex $index, InstalledPackages $installed): CurrencyReport
    {
        $problems = [];
        $rows = [];
        $indexBehind = [];

        foreach ($index->providers() as $service => $provider) {
            foreach (self::SLOTS as $slot) {
                $name = $provider['packages'][$slot]['name'];
                $want = InstalledPackages::normalize($provider['packages'][$slot]['version']);
                $have = $installed->version($name);

                $behind = $have !== null && version_compare($have, $want, '<');
                $ahead = $have !== null && version_compare($have, $want, '>');

                $rows[] = [
                    'service' => $service,
                    'slot' => $slot,
                    'package' => $name,
                    'want' => $want,
                    'have' => $have,
                    'current' => $have !== null && ! $behind,
                    'ahead' => $ahead,
                ];

                if ($have === null) {
                    $problems[] = "{$name} is not installed — the index names {$want}";
                } elseif ($behind) {
                    $problems[] = "{$name} is installed at {$have}, behind the {$want} the index names";
                } elseif ($ahead) {
                    $indexBehind[] = ['package' => $name, 'installed' => $have, 'index' => $want];
                }
            }
        }

        return new CurrencyReport($problems, count($rows), $rows, $indexBehind);
    }
}
