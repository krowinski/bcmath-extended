<?php

declare(strict_types=1);

namespace BCMathExtended\Tests\Unit;

use BCMathExtended\BC;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Behaviour that is not a plain "value in -> value out" comparison with Python.
 */
final class BugfixTest extends TestCase
{
    protected function setUp(): void
    {
        BC::setTrimTrailingZeroes(true);
        BC::setScale(7);
    }

    public function testRandStaysInRangeAndHitsBothEnds(): void
    {
        $seen = [];
        for ($i = 0; $i < 3000; ++$i) {
            $seen[(string)BC::rand(-2, 2)] = true;
        }
        self::assertEqualsCanonicalizing(['-2', '-1', '0', '1', '2'], array_keys($seen));
    }

    public function testRandIsRoughlyUniformAroundZero(): void
    {
        $counts = array_fill(-1, 3, 0);
        $n = 9000;
        for ($i = 0; $i < $n; ++$i) {
            ++$counts[(int)(string)BC::rand(-1, 1)];
        }
        foreach ($counts as $value => $count) {
            self::assertEqualsWithDelta($n / 3, $count, $n * 0.05, "value $value");
        }
    }

    public function testRandHugeRange(): void
    {
        $min = '-100000000000000000000000000000000000000';
        $max = '100000000000000000000000000000000000000';
        for ($i = 0; $i < 50; ++$i) {
            $r = BC::rand($min, $max);
            self::assertSame(-1 !== BC::compare($r, $min) && 1 !== BC::compare($r, $max), true);
        }
    }

    public function testBaseConversionRestoresScaleEvenOnException(): void
    {
        BC::setScale(7);
        try {
            BC::dec2bin('10', 300);
            self::fail('expected exception');
        } catch (InvalidArgumentException) {
        }
        self::assertSame('0.3333333', (string)BC::div(1, 3));

        BC::dec2bin('255');
        BC::bin2dec("\x01\x00");
    }

    public function testPowFractionalOfZeroAndNegativeBase(): void
    {
        self::assertSame('0', (string)BC::pow(0, '0.5'));
        self::assertSame('1', (string)BC::pow(0, 0));

        $this->expectException(InvalidArgumentException::class);
        BC::pow('-8', '0.5');
    }

    public function testPowZeroToNegativeFractionalThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BC::pow(0, '-0.5');
    }

    public function testMinMaxWithoutArguments(): void
    {
        self::assertNull(BC::max());
        self::assertNull(BC::min());
        self::assertNull(BC::max([]));
    }

    public static function invalidCallProvider(): iterable
    {
        yield 'gcd of a fraction' => [
            static fn () => BC::gcd('1.5', 3),
        ];
        yield 'lcm of a fraction' => [
            static fn () => BC::lcm(2, '0.5'),
        ];
        yield 'bitNot of a fraction' => [
            static fn () => BC::bitNot('1.5'),
        ];
        yield 'negative shift' => [
            static fn () => BC::shiftLeft(1, -1),
        ];
        yield 'isEven of a fraction' => [
            static fn () => BC::isEven('1.5'),
        ];
        yield 'clamp min greater than max' => [
            static fn () => BC::clamp(1, 5, 2),
        ];
        yield 'average of nothing' => [
            static fn () => BC::average([]),
        ];
        yield 'median of nothing' => [
            static fn () => BC::median([]),
        ];
        yield 'sample variance of one value' => [
            static fn () => BC::variance([1], true),
        ];
        yield 'toInt overflow' => [
            static fn () => BC::toInt('9223372036854775808'),
        ];
        yield 'toInt underflow' => [
            static fn () => BC::toInt('-9223372036854775809'),
        ];
        yield 'fromFloat INF' => [
            static fn () => BC::fromFloat(INF),
        ];
        yield 'even root of negative' => [
            static fn () => BC::nthRoot(-4, 2),
        ];
        yield 'root degree zero' => [
            static fn () => BC::nthRoot(4, 0),
        ];
        yield 'root degree fraction' => [
            static fn () => BC::nthRoot(4, '2.5'),
        ];
        yield 'log base one' => [
            static fn () => BC::logBase(10, 1),
        ];
        yield 'log base zero' => [
            static fn () => BC::logBase(10, 0),
        ];
        yield 'log base negative' => [
            static fn () => BC::logBase(10, -2),
        ];
        yield 'invalid digit' => [
            static fn () => BC::bindec('102'),
        ];
        yield 'empty digits' => [
            static fn () => BC::hexdec(''),
        ];
        yield 'base too small' => [
            static fn () => BC::baseConvert('1', 1, 10),
        ];
        yield 'base too big' => [
            static fn () => BC::baseConvert('1', 10, 37),
        ];
        yield 'intdiv by zero' => [
            static fn () => BC::intdiv(1, '0.0'),
        ];
        yield 'divmod by zero' => [
            static fn () => BC::divmod(1, 0),
        ];
        yield 'rand with max below min' => [
            static fn () => BC::rand('5.5', '5.2'),
        ];
        yield 'exp of a huge number' => [
            static fn () => BC::exp('10000000'),
        ];
    }

    #[DataProvider('invalidCallProvider')]
    public function testInvalidCallsThrow(\Closure $call): void
    {
        $this->expectException(InvalidArgumentException::class);
        $call();
    }

    public function testLogarithmSpecialValues(): void
    {
        self::assertSame('-INF', BC::log10(0));
        self::assertSame('NAN', BC::log2(-1));
        self::assertSame('0', (string)BC::logBase(1, 7));
    }

    public function testDivmodKeepsDividendEqualToQuotientTimesDivisorPlusRemainder(): void
    {
        foreach ([['-7', '2'], ['7', '-2'], ['-7.5', '2.5'], ['0.3', '0.1'], ['-0.0001', '3']] as [$a, $b]) {
            [$q, $r] = BC::divmod($a, $b);
            self::assertSame(0, BC::compare(BC::add(BC::mul($q, $b), $r), $a, 20), "$a divmod $b");
            self::assertSame(BC::sign($r) === 0 ? 0 : BC::sign($b), BC::sign($r));
        }
    }

    public function testGetDecimalsLength(): void
    {
        self::assertSame(3, BC::getDecimalsLength('12.345'));
        self::assertSame(0, BC::getDecimalsLength('12'));
        self::assertSame(0, BC::getDecimalsLength(7));
    }

    public function testMethodsAreIndependentOfGlobalScale(): void
    {
        BC::setScale(0);
        self::assertSame(-1, BC::sign('-0.0000001'));
        self::assertSame('0.6931471805599453094172321214581765680755001343602552541206800094933936219696947156058633269964186875', (string)BC::log(2));
    }
}
