<?php

declare(strict_types=1);

namespace App\Lab;

final class CurrencyReport
{
    /**
     * @param  list<string>  $problems  one sentence per package that is not current, naming it
     * @param  int  $checked  how many packages were compared — the denominator
     * @param  list<array{service: string, slot: string, package: string, want: string, have: ?string, current: bool}>  $rows
     */
    public function __construct(
        public readonly array $problems,
        public readonly int $checked,
        public readonly array $rows,
    ) {}
}
