<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\MoneyService;
use InvalidArgumentException;
use Tests\Support\TestRunner;

final class MoneyServiceTest
{
    public function testRoundingHalfAwayFromZeroEdgeCases(): void
    {
        $money = new MoneyService();

        TestRunner::assertSame('1.01', $money->roundMoney('1.005'));
        TestRunner::assertSame('1.00', $money->roundMoney('1.004'));
        TestRunner::assertSame('-1.01', $money->roundMoney('-1.005'));
        TestRunner::assertSame('-1.00', $money->roundMoney('-1.004'));
        TestRunner::assertSame('0.00', $money->roundMoney('-0.004'));
        TestRunner::assertSame('2.50', $money->roundMoney('2.5'));
    }

    public function testRejectsFloatsAndIntegers(): void
    {
        $money = new MoneyService();

        TestRunner::assertThrows(InvalidArgumentException::class, static fn () => $money->add('1.00', 2.5));
        TestRunner::assertThrows(InvalidArgumentException::class, static fn () => $money->roundMoney(1.005));
        TestRunner::assertThrows(InvalidArgumentException::class, static fn () => $money->mul('10.00', 2));
    }

    public function testArithmeticOperationsAndRepeatedPrecision(): void
    {
        $money = new MoneyService();

        $sum = '0.00';
        for ($i = 0; $i < 100; $i++) {
            $sum = $money->add($sum, '0.10', MoneyService::MONEY_SCALE);
        }
        TestRunner::assertSame('10.00', $sum);

        TestRunner::assertSame('33.3333', $money->div('100', '3'));
        TestRunner::assertSame('12.50', $money->sub('20.00', '7.50', MoneyService::MONEY_SCALE));
        TestRunner::assertSame('€1,234.57', $money->format('1234.565'));
    }

    public function testDivisionByZeroThrows(): void
    {
        $money = new MoneyService();
        TestRunner::assertThrows(InvalidArgumentException::class, static fn () => $money->div('10.00', '0.0000'));
    }
}
