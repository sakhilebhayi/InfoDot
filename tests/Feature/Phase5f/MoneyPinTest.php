<?php

namespace Tests\Feature\Phase5f;

use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins Money::format as it is today: the words for a missing amount or currency, two decimals with a space as the
 * thousands separator, whole units for the currencies without a minor unit, and the currency code written exactly as it was given.
 */
class MoneyPinTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_amount_or_currency_reads_no_price_set(): void
    {
        $this->assertSame('No price set', Money::format(null, 'ZAR'));
        $this->assertSame('No price set', Money::format(1000, null));
        $this->assertSame('No price set', Money::format(null, null));
    }

    public function test_cents_are_shown_with_two_decimals_and_a_space_between_thousands(): void
    {
        $this->assertSame('ZAR 1 234.56', Money::format(123456, 'ZAR'));
        $this->assertSame('ZAR 1 234 567.89', Money::format(123456789, 'ZAR'));
        $this->assertSame('USD 12.00', Money::format(1200, 'USD'));
        $this->assertSame('ZAR 0.05', Money::format(5, 'ZAR'));
        $this->assertSame('ZAR 0.00', Money::format(0, 'ZAR'));
    }

    public function test_a_negative_amount_keeps_its_sign_after_the_code(): void
    {
        $this->assertSame('ZAR -1 234.56', Money::format(-123456, 'ZAR'));
    }

    public function test_currencies_without_a_minor_unit_are_shown_in_whole_units(): void
    {
        foreach (['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'] as $code) {
            $this->assertSame($code.' 123 456', Money::format(123456, $code), $code);
        }
    }

    public function test_the_currency_code_is_trimmed_and_written_in_capitals_and_an_empty_one_leaves_the_amount_alone(): void
    {
        $this->assertSame('JPY 123 456', Money::format(123456, 'jpy'), 'matched as JPY, so no decimals');
        $this->assertSame('ZAR 1.00', Money::format(100, ' zar '));
        $this->assertSame('ABC 1.00', Money::format(100, 'ABC'));
        $this->assertSame('1.00', Money::format(100, ''));
    }
}
