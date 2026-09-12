<?php

declare(strict_types=1);

namespace App\Lab\Lanes;

use RuntimeException;

/**
 * Every lane the lab declares, available or not.
 *
 * Declared, not discovered: a lane missing from this list would simply never be
 * compared, and a parity suite quietly running one engine looks exactly like one
 * running three. So the lanes are named here and each says for itself whether it
 * can run — an unavailable lane is REPORTED, never dropped.
 */
final class LaneRegistry
{
    /** @var array<string,Lane> */
    private array $lanes = [];

    /** @param list<Lane> $lanes */
    public function __construct(array $lanes = [])
    {
        foreach ($lanes as $lane) {
            $this->lanes[$lane->name()] = $lane;
        }
    }

    /** @return array<string,Lane> */
    public function all(): array
    {
        return $this->lanes;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->lanes);
    }

    public function get(string $name): Lane
    {
        return $this->lanes[$name] ?? throw new RuntimeException("no lane named {$name} — the lab declares ".implode(', ', $this->names()));
    }

    public function has(string $name): bool
    {
        return isset($this->lanes[$name]);
    }

    /** @return array<string,Lane> the lanes that can actually run right now */
    public function ready(): array
    {
        return array_filter($this->lanes, static fn (Lane $lane): bool => $lane->unavailable() === null);
    }

    /**
     * Why each unavailable lane cannot run.
     *
     * @return array<string,string> lane name => the reason
     */
    public function skipped(): array
    {
        $skipped = [];
        foreach ($this->lanes as $name => $lane) {
            if (($reason = $lane->unavailable()) !== null) {
                $skipped[$name] = $reason;
            }
        }

        return $skipped;
    }
}
