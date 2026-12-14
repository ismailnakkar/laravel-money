<?php

declare(strict_types=1);

namespace ExactMoney\Tests;

use ExactMoney\InvalidAmount;
use ExactMoney\Money;
use Illuminate\Support\Number;
use InvalidArgumentException;
use NumberFormatter;
use PHPUnit\Framework\Attributes\DataProvider;

final class DecimalTest extends TestCase
{
    public function test_a_percentage_prints_in_the_given_language(): void
    {
        $this->assertSame('12,5', Money::decimal('12.5', locale: 'fr'));
        $this->assertSame('12.5', Money::decimal('12.5', locale: 'en'));
    }

    public function test_the_language_defaults_to_laravels_number_locale(): void
    {
        $this->assertSame('12.5', Money::decimal('12.5'));
        $this->assertSame('12,5', Number::withLocale('fr', fn () => Money::decimal('12.5')));
    }

    public function test_a_locale_keeps_the_numbering_system_it_names(): void
    {
        $this->assertSame('12.5', Money::decimal('12.5', locale: 'ar@numbers=latn'));
        $this->assertSame('١٢٫٥', Money::decimal('12.5', locale: 'ar@numbers=arab'));
        $this->assertSame('12,5', Number::withLocale('fr@numbers=latn', fn () => Money::decimal('12.5')));
    }

    /** @return iterable<array{string}> */
    public static function locales(): iterable
    {
        foreach (['en', 'fr', 'fr_CH', 'de', 'de_CH', 'es', 'hi', 'he', 'fa', 'ar@numbers=arab', 'ar@numbers=latn'] as $locale) {
            yield $locale => [$locale];
        }
    }

    #[DataProvider('locales')]
    public function test_it_prints_what_icu_prints_where_a_float_is_exact(string $locale): void
    {
        $icu = new NumberFormatter($locale, NumberFormatter::DECIMAL);

        $this->assertSame($icu->format(-1234567.5), Money::decimal('-1234567.5', locale: $locale));
        $this->assertSame($icu->format(0.25), Money::decimal('0.25', locale: $locale));
    }

    public function test_every_digit_survives_where_a_float_would_lose_some(): void
    {
        $this->assertSame('99,999,999.999999999', Money::decimal('99999999.999999999'));
        $this->assertSame('9,007,199,254,740,993', Money::decimal('9007199254740993'));
        $this->assertSame('9,223,372,036,854,775,807.000000001', Money::decimal('9223372036854775807.000000001'));
    }

    public function test_a_whole_part_past_an_int_is_refused_rather_than_misprinted(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::decimal('9223372036854775808');
    }

    public function test_trailing_zeros_are_dropped(): void
    {
        $this->assertSame('15', Money::decimal('15.000000000'));
        $this->assertSame('12.5', Money::decimal('12.500'));
        $this->assertSame('0', Money::decimal('0.000'));
    }

    public function test_given_decimals_it_truncates_and_pads(): void
    {
        $this->assertSame('12.50', Money::decimal('12.5', 2));
        $this->assertSame('1.99', Money::decimal('1.999', 2));
        $this->assertSame('12', Money::decimal('12.9', 0));
    }

    public function test_a_negative_zero_prints_without_its_sign(): void
    {
        $this->assertSame('0', Money::decimal('-0.000'));
        $this->assertSame('0.00', Money::decimal('-0.001', 2));
        $this->assertSame('-0.5', Money::decimal('-0.5'));
    }

    public function test_a_float_is_refused(): void
    {
        $this->expectException(InvalidAmount::class);

        Money::decimal(12.5);
    }
}
