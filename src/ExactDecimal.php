<?php

declare(strict_types=1);

namespace ExactMoney;

/** @internal What the package takes as an exact decimal: an optional minus, digits, then an optional dot and digits. */
final class ExactDecimal
{
    /**
     * With $decimals, at most that many decimals; with 0, none.
     *
     * @phpstan-assert-if-true numeric-string $value
     */
    public static function matches(string $value, ?int $decimals = null): bool
    {
        $fraction = match (true) {
            $decimals === null => '(?:\.\d+)?',
            $decimals > 0      => "(?:\\.\\d{1,{$decimals}})?",
            default            => '',
        };

        return preg_match("/^-?\\d+{$fraction}$/D", $value) === 1;
    }
}
