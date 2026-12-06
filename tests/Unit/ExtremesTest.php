<?php

declare(strict_types=1);

namespace BCMathExtended\Tests\Unit;

use BCMathExtended\BC;
use PHPUnit\Framework\TestCase;

/**
 * Edge cases: huge and tiny magnitudes, zeros, boundaries, round trips and well-known constants.
 */
final class ExtremesTest extends TestCase
{
    protected function setUp(): void
    {
        BC::setTrimTrailingZeroes(true);
        BC::setScale(10);
    }

    public function testHugeIntegersKeepEveryDigit(): void
    {
        $big = '1' . str_repeat('0', 1000);
        self::assertSame('2' . str_repeat('0', 1000), (string)BC::add($big, $big));
        self::assertSame('1' . str_repeat('0', 2000), (string)BC::mul($big, $big));
        self::assertSame($big, (string)BC::div('1' . str_repeat('0', 2000), $big));
        self::assertSame('0', (string)BC::sub($big, $big));
        self::assertSame('9' . str_repeat('9', 999), (string)BC::sub($big, 1));
    }

    public function testTinyNumbers(): void
    {
        self::assertSame('0.' . str_repeat('0', 99) . '1', (string)BC::convertToNumber('1E-100'));
        self::assertSame('0.' . str_repeat('0', 49) . '2', (string)BC::mul('1E-50', '2', 60));
        self::assertSame('0', (string)BC::mul('1E-50', '1E-50', 10));
        self::assertSame(1, BC::sign('1E-100'));
        self::assertSame(-1, BC::sign('-1E-100'));
        self::assertSame(1, BC::compare('1E-100', 0, 100));
    }

    public function testZeroEverywhere(): void
    {
        self::assertSame('0', (string)BC::add(0, '-0'));
        self::assertSame('0', (string)BC::mul('-5', 0));
        self::assertSame('0', (string)BC::div(0, '-7'));
        self::assertSame('1', (string)BC::pow(0, 0));
        self::assertSame('0', (string)BC::sqrt(0));
        self::assertSame('0', (string)BC::nthRoot(0, 5));
        self::assertSame('1', (string)BC::fact(0));
        self::assertSame('1', (string)BC::fact(1));
        self::assertSame('0', (string)BC::gcd(0, 0));
        self::assertSame('7', (string)BC::gcd(0, -7));
        self::assertSame('0', (string)BC::lcm(0, 9));
        self::assertSame('0', BC::dechex(0));
        self::assertSame('0', BC::decbin('-0.9'));
        self::assertSame('0', BC::hexdec('-0x0'));
        self::assertSame('0', BC::baseConvert('0', 2, 36));
        self::assertSame('0', (string)BC::bitNot(-1));
        self::assertSame('0', (string)BC::bitAnd(0, '123456789012345678901234567890'));
        self::assertSame('3', (string)BC::pi(0));
    }

    public function testProjectEulerFacts(): void
    {
        $power = (string)BC::pow(2, 1000);
        self::assertSame(302, strlen($power));
        self::assertSame(1366, array_sum(str_split($power)));
        self::assertSame('9376', substr($power, -4));
        self::assertSame('9376', (string)BC::powMod(2, 1000, 10000));

        $factorial = (string)BC::fact(100);
        self::assertSame(158, strlen($factorial));
        self::assertSame(648, array_sum(str_split($factorial)));

        $f1000 = (string)BC::fact(1000);
        self::assertSame(2568, strlen($f1000));
        self::assertSame(249, strlen($f1000) - strlen(rtrim($f1000, '0')));
    }

    public function testBaseConversionRoundTripsOfHugeNumbers(): void
    {
        $number = (string)BC::pow(2, 4096);
        foreach ([2, 3, 7, 16, 36] as $base) {
            self::assertSame($number, BC::baseConvert(BC::baseConvert($number, 10, $base), $base, 10), "base $base");
        }
        self::assertSame('1' . str_repeat('0', 4096), BC::decbin($number));
        self::assertSame('1' . str_repeat('0', 1024), BC::dechex($number));
        self::assertSame($number, BC::bindec('1' . str_repeat('0', 4096)));
        self::assertSame('-' . $number, BC::hexdec('-1' . str_repeat('0', 1024)));
        self::assertSame($number, BC::bin2dec(BC::dec2bin($number)));
    }

    public function testBaseConversionOfIntBoundaries(): void
    {
        self::assertSame('7fffffffffffffff', BC::dechex((string)PHP_INT_MAX));
        self::assertSame('-8000000000000000', BC::dechex((string)PHP_INT_MIN));
        self::assertSame('9223372036854775808', BC::hexdec('8000000000000000'));
        self::assertSame('18446744073709551615', BC::hexdec('ffffffffffffffff'));
        self::assertSame('ffffffffffffffff', BC::dechex('18446744073709551615'));
        self::assertSame('10000000000000000', BC::dechex('18446744073709551616'));
        self::assertSame(PHP_INT_MAX, BC::toInt((string)PHP_INT_MAX));
        self::assertSame(PHP_INT_MIN, BC::toInt((string)PHP_INT_MIN));
        self::assertSame(-5, BC::toInt('-5.99'));
    }

    public function testBitOperationsWithNegativesAndHugeValues(): void
    {
        $big = (string)BC::pow(2, 200);
        self::assertSame('0', (string)BC::bitAnd($big, BC::sub($big, 1)));
        self::assertSame(BC::sub(BC::mul($big, 2), 1)->__toString(), (string)BC::bitOr($big, BC::sub($big, 1)));
        self::assertSame(BC::sub(BC::mul($big, 2), 1)->__toString(), (string)BC::bitXor($big, BC::sub($big, 1)));
        // two's complement identities: -x = ~x + 1, x & -x isolates the lowest set bit
        self::assertSame('-' . $big, (string)BC::add(BC::bitNot($big), 1));
        self::assertSame('8', (string)BC::bitAnd(24, -24));
        self::assertSame('-1', (string)BC::bitOr(-1, 123456));
        self::assertSame('123456', (string)BC::bitAnd(-1, 123456));
        self::assertSame((string)PHP_INT_MIN, (string)BC::bitAnd(PHP_INT_MIN, -1));
    }

    public function testShiftsAtTheLimits(): void
    {
        self::assertSame('5', (string)BC::shiftLeft(5, 0));
        self::assertSame('5', (string)BC::shiftRight(5, 0));
        self::assertSame((string)BC::pow(2, 1000), (string)BC::shiftLeft(1, 1000));
        self::assertSame('1', (string)BC::shiftRight(BC::pow(2, 1000), 1000));
        self::assertSame('0', (string)BC::shiftRight(5, 1000));
        self::assertSame('-1', (string)BC::shiftRight(-5, 1000));
        self::assertSame('-3', (string)BC::shiftRight(-5, 1));
    }

    public function testTranscendentalExtremes(): void
    {
        // Kahan's famous argument: sin / cos of 10^22
        self::assertStringStartsWith('-0.85220084976718880177', (string)BC::sin('1E22', 25));
        self::assertStringStartsWith('0.52321478539513894549', (string)BC::cos('1E22', 25));

        // ln(10^-1000) = -1000 ln(10); ln(10^1000) = 1000 ln(10)
        $ln10 = BC::log(10, 40);
        self::assertSame(
            (string)BC::mul($ln10, -1000, 30),
            (string)BC::log('0.' . str_repeat('0', 999) . '1', 30)
        );
        self::assertSame((string)BC::mul($ln10, 1000, 30), (string)BC::log('1' . str_repeat('0', 1000), 30));

        // exp is the inverse of log, also far from 1
        foreach (['-1000', '-50.5', '0.0000001', '300', '700.25'] as $x) {
            $roundTrip = BC::log(BC::exp($x, 700), 20);
            self::assertSame(0, BC::compare($roundTrip, $x, 15), "log(exp($x))");
        }
        self::assertSame('1', (string)BC::exp(0));
        self::assertSame('1', (string)BC::exp('1E-200', 50));

        self::assertSame('-3', (string)BC::nthRoot(-27, 3));
        self::assertSame('10', (string)BC::nthRoot('1' . str_repeat('0', 300), 300));
        self::assertSame('0.1', (string)BC::nthRoot('0.001', 3));
        self::assertSame('0', (string)BC::sin(0));
        self::assertSame('1', (string)BC::cos(0));
        self::assertSame('0.7853981633', (string)BC::atan(1, 10));
        self::assertStringStartsWith('1.5707963267', (string)BC::atan('1E50', 15));
        self::assertStringStartsWith('-1.5707963267', (string)BC::atan('-1E50', 15));
    }

    public function testPowerExtremes(): void
    {
        self::assertSame('-1', (string)BC::pow('-1', 1001));
        self::assertSame('1', (string)BC::pow('-1', 1000));
        self::assertSame('0.' . str_repeat('0', 29) . '1', (string)BC::pow('0.1', 30, 40));
        self::assertSame('1', (string)BC::pow('123.456', 0));
        self::assertSame('0.125', (string)BC::pow(2, -3));
        self::assertSame('0', (string)BC::powMod('123456789', 0, 1));
        self::assertSame('1', (string)BC::powMod('123456789', 0, 7));
        self::assertSame('0', (string)BC::powMod(0, 5, 7));
    }

    public function testRandBoundaries(): void
    {
        self::assertSame('5', (string)BC::rand(5, 5));
        self::assertSame('-3', (string)BC::rand('-3', '-3'));
        for ($i = 0; $i < 200; ++$i) {
            $r = BC::rand((string)PHP_INT_MIN, (string)PHP_INT_MAX);
            self::assertTrue(BC::compare($r, (string)PHP_INT_MIN) >= 0 && BC::compare($r, (string)PHP_INT_MAX) <= 0);
        }
        // range wider than a PHP int, around zero and shifted far away
        $min = '-' . str_repeat('9', 40);
        $max = str_repeat('9', 40);
        for ($i = 0; $i < 50; ++$i) {
            $r = BC::rand($min, $max);
            self::assertTrue(BC::compare($r, $min) >= 0 && BC::compare($r, $max) <= 0);
        }
        $far = '1' . str_repeat('0', 50);
        $r = BC::rand($far, BC::add($far, 2));
        self::assertTrue(in_array((string)$r, [$far, BC::add($far, 1)->__toString(), BC::add($far, 2)->__toString()], true));
    }

    public function testStatisticsExtremes(): void
    {
        self::assertSame('7', (string)BC::median([7]));
        self::assertSame('0', (string)BC::variance(['5', '5', '5', '5']));
        self::assertSame('0', (string)BC::variance([1], false));
        self::assertSame('2', (string)BC::median([1, 3]));
        $huge = '1' . str_repeat('0', 100);
        self::assertSame($huge, (string)BC::average([$huge, $huge, $huge]));
        self::assertSame('0', (string)BC::sum(['1E-100', '-1E-100'], 100));
        self::assertSame('0', (string)BC::sum([]));
        self::assertSame('-0.5', (string)BC::clamp('-0.5', '-1', '1'));
        self::assertSame('1', (string)BC::clamp('1E100', '-1', '1'));
        self::assertSame('-1', (string)BC::clamp('-1E100', '-1', '1'));
        self::assertSame('5', (string)BC::clamp(5, 5, 5));
    }

    public function testRoundingAndFormattingExtremes(): void
    {
        self::assertSame('0.00', BC::format('-0.001', 2));
        self::assertSame('-1,000,000.50', BC::format('-1000000.495', 2));
        self::assertSame('1,' . str_repeat('000,', 33) . '000', BC::format('1' . str_repeat('0', 102)));
        self::assertSame('-1', (string)BC::floor('-0.0000000001'));
        self::assertSame('1', (string)BC::ceil('0.0000000001'));
        self::assertSame('0', (string)BC::ceil('-0.9999999999'));
        self::assertSame('-0.9', (string)BC::truncate('-0.99999', 1));
        self::assertSame('1', (string)BC::round('0.5'));
        self::assertSame('-1', (string)BC::round('-0.5'));
        self::assertSame('0', (string)BC::round('0.49999999999999999999'));
        self::assertSame('1000', (string)BC::convertToNumber('1E3'));
        self::assertSame('0.001', (string)BC::convertToNumber('1E-3'));
        self::assertSame('-12300', (string)BC::convertToNumber('-1.23E+4'));
    }

    public function testTrailingZeroesAreTrimmedOnlyWhereTheyAreFractional(): void
    {
        self::assertSame('100', (string)BC::add('100', 0));
        self::assertSame('100', (string)BC::mul('10', '10'));
        self::assertSame('2.2', (string)BC::add('1.10', '1.10'));
        self::assertSame('5', (string)BC::sub('5.5', '0.5'));
        self::assertSame('0.125', (string)BC::div(1, 8));
        self::assertSame('0', (string)BC::sub(1, 1));
        self::assertSame('0', (string)BC::mul('0.0', '5.00'));
        self::assertSame('-10', (string)BC::mul('-2.50', '4'));
        self::assertSame('1000000', (string)BC::mul('1000', '1000'));
        self::assertSame('0.1', (string)BC::mul('0.10', '1'));

        BC::setTrimTrailingZeroes(false);
        self::assertSame('2.20', (string)BC::add('1.10', '1.10', 2));
        self::assertSame('100', (string)BC::mul('10', '10', 0));
    }

    public function testDivisionAndModuloExtremes(): void
    {
        self::assertSame('-2', (string)BC::intdiv('-7', 3));
        self::assertSame('2', (string)BC::mod('-7', 3));
        $big = '1' . str_repeat('0', 200);
        [$q, $r] = BC::divmod($big, 7);
        self::assertSame($big, (string)BC::add(BC::mul($q, 7), $r));
        self::assertSame('1', (string)BC::mod($big, 3));
        self::assertSame('0.' . str_repeat('3', 100), (string)BC::div(1, 3, 100));
        self::assertSame('0', (string)BC::div(1, '1' . str_repeat('0', 50), 10));
    }
}
