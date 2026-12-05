<?php

declare(strict_types=1);

namespace ExactMoney;

/** @internal Money::compact()'s suffixes, largest first: an amount takes the first one it reaches. */
enum CompactUnit: string
{
    case billion = 'B';
    case million = 'M';
    case thousand = 'K';

    /** @return numeric-string */
    public function divisor(): string
    {
        return match ($this) {
            self::billion  => '1000000000',
            self::million  => '1000000',
            self::thousand => '1000',
        };
    }
}
