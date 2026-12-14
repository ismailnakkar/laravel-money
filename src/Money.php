<?php

declare(strict_types=1);

namespace ExactMoney;

use BcMath\Number;
use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Support\Number as LaravelNumber;
use InvalidArgumentException;
use JsonSerializable;
use NumberFormatter;
use RoundingMode;
use Stringable;

/** An exact decimal. Immutable: every method hands back a new amount. */
final readonly class Money implements Castable, JsonSerializable, Stringable
{
    /** The scale to divide at: no money column keeps more. */
    public const int SCALE = 9;

    /** @param  numeric-string  $value */
    private function __construct(public string $value) {}

    /**
     * Floats and bools are in the type only to be refused: a file without strict_types would hand 99.99 over as the int
     * 99, and false as 0.
     */
    public static function of(self|string|int|float|bool $amount): self
    {
        if ($amount instanceof self) {
            return $amount;
        }

        if (is_float($amount) || is_bool($amount)) {
            throw new InvalidAmount(get_debug_type($amount) . ' ' . var_export($amount, true));
        }

        $exact = (string)$amount;

        if (! ExactDecimal::matches($exact)) {
            throw new InvalidAmount($exact);
        }

        return new self($exact);
    }

    public static function zero(): self
    {
        return new self('0');
    }

    /** @param  iterable<self|string|int|float|bool>  $amounts */
    public static function sum(iterable $amounts): self
    {
        $sum = self::zero();

        foreach ($amounts as $amount) {
            $sum = $sum->add($amount);
        }

        return $sum;
    }

    public function add(self|string|int|float|bool $amount): self
    {
        return self::fromNumber($this->number()->add(self::of($amount)->number()));
    }

    public function subtract(self|string|int|float|bool $amount): self
    {
        return self::fromNumber($this->number()->sub(self::of($amount)->number()));
    }

    public function multiply(self|string|int|float|bool $factor): self
    {
        return self::fromNumber($this->number()->mul(self::of($factor)->number()));
    }

    /** Truncated at $decimals, as bcdiv() is. */
    public function divide(self|string|int|float|bool $divisor, int $decimals = self::SCALE): self
    {
        return new self(bcdiv($this->value, self::of($divisor)->value, $decimals));
    }

    /** Pads to $decimals. Truncates unless told otherwise, so a printed or paid figure is never larger than the stored one. */
    public function cut(int $decimals, RoundingMode $mode = RoundingMode::TowardsZero): self
    {
        return new self(bcround($this->value, $decimals, $mode));
    }

    /** The exact product, cut once: rounding twice can land on the other side of a tie. */
    public function percent(self|string|int|float|bool $percent, int $decimals = self::SCALE, RoundingMode $mode = RoundingMode::TowardsZero): self
    {
        return self::fromNumber($this->number()->mul(self::of($percent)->number())->div('100'))->cut($decimals, $mode);
    }

    /** Negative, zero or positive, as `<=>` is. */
    public function compare(self|string|int|float|bool $amount): int
    {
        return $this->number()->compare(self::of($amount)->number());
    }

    public function equals(self|string|int|float|bool $amount): bool
    {
        return $this->compare($amount) === 0;
    }

    public function isGreaterThan(self|string|int|float|bool $amount): bool
    {
        return $this->compare($amount) > 0;
    }

    public function isLessThan(self|string|int|float|bool $amount): bool
    {
        return $this->compare($amount) < 0;
    }

    public function isAtLeast(self|string|int|float|bool $amount): bool
    {
        return $this->compare($amount) >= 0;
    }

    public function isAtMost(self|string|int|float|bool $amount): bool
    {
        return $this->compare($amount) <= 0;
    }

    public function isZero(): bool
    {
        return $this->equals(0);
    }

    public function isPositive(): bool
    {
        return $this->isGreaterThan(0);
    }

    public static function balance(self|string|int|float|bool $amount, ?int $decimals = null): string
    {
        return self::format($amount, $decimals ?? config()->integer('money.balance_decimals'));
    }

    public static function price(self|string|int|float|bool $amount): string
    {
        return self::format($amount, 2);
    }

    public static function compact(self|string|int|float|bool $amount): string
    {
        $amount = self::of($amount)->value;
        $size = ltrim($amount, '-');

        foreach (CompactUnit::cases() as $unit) {
            if (bccomp($size, $unit->divisor(), 0) >= 0) {
                $scaled = bcdiv($amount, $unit->divisor(), 1);

                return self::format($scaled, str_ends_with($scaled, '.0') ? 0 : 1) . $unit->value;
            }
        }

        return self::format($amount, 0);
    }

    /**
     * In $locale's digits, grouping and decimal sign, Laravel's Number locale by default: every decimal without trailing
     * zeros, or truncated and padded to $decimals. ICU takes an int or a float, so it gets the whole part as an int.
     */
    public static function decimal(self|string|int|float|bool $amount, ?int $decimals = null, ?string $locale = null): string
    {
        $amount = $decimals === null ? self::of($amount) : self::of($amount)->cut($decimals);
        [$whole, $fraction] = explode('.', ltrim($amount->value, '-') . '.');

        if (self::of($whole)->isGreaterThan(PHP_INT_MAX)) {
            throw new InvalidArgumentException("[{$amount->value}] is too large to print: its whole part passes PHP_INT_MAX.");
        }

        $formatter = new NumberFormatter($locale ?? LaravelNumber::defaultLocale(), NumberFormatter::DECIMAL);
        $fraction = $decimals === null ? rtrim($fraction, '0') : $fraction;
        $digits = array_map($formatter->format(...), range(0, 9));
        $fraction = $fraction === '' ? '' : $formatter->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL) . strtr($fraction, $digits);
        [$prefix, $suffix] = $amount->isLessThan(0)
            ? [$formatter->getTextAttribute(NumberFormatter::NEGATIVE_PREFIX), $formatter->getTextAttribute(NumberFormatter::NEGATIVE_SUFFIX)]
            : ['', ''];

        return $prefix . $formatter->format((int)$whole) . $fraction . $suffix;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    /** @param  array<int, string>  $arguments */
    public static function castUsing(array $arguments): MoneyCast
    {
        return new MoneyCast;
    }

    private function number(): Number
    {
        return new Number($this->value);
    }

    private static function fromNumber(Number $number): self
    {
        return self::of($number->value);
    }

    /** Grouped by hand, on the string: `number_format` takes a float. */
    private static function format(self|string|int|float|bool $amount, int $decimals): string
    {
        [$whole, $fraction] = explode('.', self::of($amount)->cut($decimals)->value . '.');

        $sign = str_starts_with($whole, '-') ? '-' : '';
        $grouped = strrev(implode(',', str_split(strrev(ltrim($whole, '-')), 3)));

        return $sign . config()->string('money.symbol') . $grouped . ($decimals > 0 ? '.' . $fraction : '');
    }
}
