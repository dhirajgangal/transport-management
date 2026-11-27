<?php

namespace Tests\Unit;

use App\Domain\Shared\Support\Money;
use InvalidArgumentException;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_normalize_pads_scale(): void
    {
        $this->assertSame('101500.00', Money::normalize('101500'));
        $this->assertSame('9.50', Money::normalize('9.5'));
    }

    public function test_normalize_rejects_excess_scale(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::normalize('12.345');
    }

    public function test_multiply_quantity_rate_without_float(): void
    {
        $this->assertSame('1125.00', Money::multiply('12.500', '90.00'));
        $this->assertSame('1000.00', Money::multiply('12.500', '80.0000', 2));
        $this->assertSame('12.500', Money::normalizeQuantity('12.5', 3));
    }

    public function test_add_avoids_binary_float_drift(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('100000000.01', Money::add('100000000.00', '0.01'));
        $this->assertSame('-1.50', Money::add('-2.00', '0.50'));
    }

    public function test_subtract_compare_abs_negate(): void
    {
        $this->assertSame('24800.00', Money::subtract('53000.00', '28200.00'));
        $this->assertSame(0, Money::compare('10.00', '10.00'));
        $this->assertTrue(Money::isZero('0.00'));
        $this->assertTrue(Money::isPositive('0.01'));
        $this->assertSame('5.00', Money::abs('-5.00'));
        $this->assertSame('-5.00', Money::negate('5.00'));
    }

    public function test_round_half_up_and_repeated_additions(): void
    {
        $this->assertSame('0.01', Money::roundHalfUp('0.005', 2));
        $this->assertSame('0.00', Money::roundHalfUp('0.004', 2));

        $sum = '0.00';
        for ($i = 0; $i < 1000; $i++) {
            $sum = Money::add($sum, '0.01');
        }

        $this->assertSame('10.00', $sum);
    }
}
