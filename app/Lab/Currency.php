<?php

declare(strict_types=1);

namespace App\Lab;

/**
 * Is every connector package installed at the version the index names?
 *
 * Two per provider: the -php package RUNS its nodes on this host, the -ui
 * package DRAWS them in the editor. Each is compared, and each disagreement is
 * named — "the lab is behind" is not something anyone can act on; "stripe-php
 * is at 0.3.1 and the index names 0.3.3" is.
 */
final class Currency
{
    private const SLOTS = ['php', 'ui'];

    public static function check(ConnectorIndex $index, InstalledPackages $installed): CurrencyReport
    {
        $problems = [];
        $rows = [];

        foreach ($index->providers() as $service => $provider) {
            foreach (self::SLOTS as $slot) {
                $name = $provider['packages'][$slot]['name'];
                $want = InstalledPackages::normalize($provider['packages'][$slot]['version']);
                $have = $installed->version($name);

                $rows[] = [
                    'service' => $service,
                    'slot' => $slot,
                    'package' => $name,
                    'want' => $want,
                    'have' => $have,
                    'current' => $have === $want,
                ];

                if ($have === null) {
                    $problems[] = "{$name} is not installed — the index names {$want}";
                } elseif ($have !== $want) {
                    $problems[] = "{$name} is installed at {$have} — the index names {$want}";
                }
            }
        }

        return new CurrencyReport($problems, count($rows), $rows);
    }
}
