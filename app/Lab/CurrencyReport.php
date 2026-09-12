<?php

declare(strict_types=1);

namespace App\Lab;

final class CurrencyReport
{
    /**
     * @param  list<string>  $problems  one sentence per package BEHIND the index, naming it
     * @param  int  $checked  how many packages were compared — the denominator
     * @param  list<array{service: string, slot: string, package: string, want: string, have: ?string, current: bool, ahead: bool}>  $rows
     * @param  list<array{package: string, installed: string, index: string}>  $indexBehind
     *                                                                                       packages the lab has moved past — a finding about the INDEX, not a failure here
     */
    public function __construct(
        public readonly array $problems,
        public readonly int $checked,
        public readonly array $rows,
        public readonly array $indexBehind = [],
    ) {}
}
