<?php

declare(strict_types=1);

namespace BCMathExtended\Tests\Unit;

use BcMath\Number;
use BCMathExtended\BC;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Compares BC against results computed independently in Python
 * (see tests/reference/generate.py, fixture: tests/fixtures/reference.json).
 */
final class ReferenceTest extends TestCase
{
    protected function setUp(): void
    {
        BC::setTrimTrailingZeroes(true);
        BC::setScale(30);
    }

    public static function cases(): iterable
    {
        $data = json_decode(
            (string)file_get_contents(__DIR__ . '/../fixtures/reference.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        foreach ($data as $i => $case) {
            yield sprintf('%s#%d %s', $case['op'], $i, substr(json_encode($case['args']), 0, 120)) => [$case];
        }
    }

    #[DataProvider('cases')]
    public function testMatchesPythonReference(array $case): void
    {
        $actual = $this->evaluate($case['op'], $case['args'], $case['scale'] ?? null);
        $expected = $case['expected'];

        switch ($case['cmp']) {
            case 'exact':
                self::assertSame($expected, (string)$actual);
                break;
            case 'int':
            case 'list':
                self::assertSame($expected, $actual);
                break;
            case 'float':
                self::assertSame((float)$expected, $actual);
                break;
            case 'numeric':
                self::assertNumericallyEqual($expected, (string)$actual);
                break;
            case 'pair':
                self::assertNumericallyEqual($expected[0], (string)$actual[0]);
                self::assertNumericallyEqual($expected[1], (string)$actual[1]);
                break;
            case 'tol':
                self::assertWithinTolerance($expected, (string)$actual, $case['tol']);
                break;
            case 'rel':
                $tolerance = (new Number(ltrim($expected, '-')))->mul($case['tol'], 400)->add('0.000000000001', 400);
                self::assertWithinTolerance($expected, (string)$actual, (string)$tolerance);
                break;
        }
    }

    private function evaluate(string $op, array $a, ?int $s): mixed
    {
        return match ($op) {
            'add' => BC::add($a[0], $a[1], $s),
            'sub' => BC::sub($a[0], $a[1], $s),
            'mul' => BC::mul($a[0], $a[1], $s),
            'div' => BC::div($a[0], $a[1], $s),
            'pow' => BC::pow($a[0], $a[1], $s),
            'sqrt' => BC::sqrt($a[0], $s),
            'exp' => BC::exp($a[0], $s),
            'log', 'logZero' => BC::log($a[0], $s),
            'log10' => BC::log10($a[0], $s),
            'log2' => BC::log2($a[0], $s),
            'logBase' => BC::logBase($a[0], $a[1], $s),
            'nthRoot' => BC::nthRoot($a[0], $a[1], $s),
            'cbrt' => BC::cbrt($a[0], $s),
            'pi' => BC::pi($s),
            'sin' => BC::sin($a[0], $s),
            'cos' => BC::cos($a[0], $s),
            'tan' => BC::tan($a[0], $s),
            'atan' => BC::atan($a[0], $s),
            'mod' => BC::mod($a[0], $a[1], $s),
            'intdiv' => BC::intdiv($a[0], $a[1]),
            'divmod' => BC::divmod($a[0], $a[1]),
            'compare' => BC::compare($a[0], $a[1], $s),
            'floor' => BC::floor($a[0], (int)($a[1] ?? 0)),
            'ceil' => BC::ceil($a[0], (int)($a[1] ?? 0)),
            'truncate' => BC::truncate($a[0], (int)$a[1]),
            'round' => BC::round($a[0], (int)$a[1]),
            'roundHalfEven' => BC::roundHalfEven($a[0], (int)$a[1]),
            'roundUp' => BC::roundUp($a[0], (int)$a[1]),
            'roundDown' => BC::roundDown($a[0], (int)$a[1]),
            'format' => BC::format($a[0], (int)$a[1], $a[2], $a[3]),
            'abs' => BC::abs($a[0]),
            'max' => BC::max($a[0]),
            'min' => BC::min($a[0]),
            'sum' => BC::sum($a[0]),
            'average' => BC::average($a[0], $s),
            'median' => BC::median($a[0], $s),
            'variance' => BC::variance($a[0], $a[1], $s),
            'clamp' => BC::clamp($a[0], $a[1], $a[2]),
            'sign' => BC::sign($a[0]),
            'isZero' => BC::isZero($a[0]),
            'isNegative' => BC::isNegative($a[0]),
            'isPositive' => BC::isPositive($a[0]),
            'isInteger' => BC::isInteger($a[0]),
            'isEven' => BC::isEven($a[0]),
            'isOdd' => BC::isOdd($a[0]),
            'toInt' => (string)BC::toInt($a[0]),
            'toFloat' => BC::toFloat($a[0]),
            'fromFloat' => BC::fromFloat((float)$a[0]),
            'convert' => BC::convertToNumber($a[0]),
            'fact' => BC::fact($a[0]),
            'gcd' => BC::gcd($a[0], $a[1]),
            'lcm' => BC::lcm($a[0], $a[1]),
            'powMod' => BC::powMod($a[0], $a[1], $a[2], $s),
            'dechex' => BC::dechex($a[0]),
            'hexdec' => BC::hexdec($a[0]),
            'decbin' => BC::decbin($a[0]),
            'bindec' => BC::bindec($a[0]),
            'decoct' => BC::decoct($a[0]),
            'octdec' => BC::octdec($a[0]),
            'baseConvert' => BC::baseConvert($a[0], $a[1], $a[2]),
            'dec2bin' => array_map('ord', str_split(BC::dec2bin($a[0], $a[1]))),
            'bin2dec' => BC::bin2dec(implode('', array_map('chr', $a[0])), $a[1]),
            'bitAnd' => BC::bitAnd($a[0], $a[1]),
            'bitOr' => BC::bitOr($a[0], $a[1]),
            'bitXor' => BC::bitXor($a[0], $a[1]),
            'bitNot' => BC::bitNot($a[0]),
            'shiftLeft' => BC::shiftLeft($a[0], $a[1]),
            'shiftRight' => BC::shiftRight($a[0], $a[1]),
        };
    }

    private static function assertWithinTolerance(string $expected, string $actual, string $tolerance): void
    {
        $diff = ltrim((string)(new Number($actual))->sub(new Number($expected)), '-');
        self::assertTrue(
            (new Number($diff))->compare(new Number($tolerance)) <= 0,
            sprintf('expected %s, got %s (tolerance %s)', $expected, $actual, $tolerance)
        );
    }

    private static function assertNumericallyEqual(string $expected, string $actual): void
    {
        $diff = (string)(new Number($actual))->sub(new Number($expected));
        self::assertMatchesRegularExpression('/^-?0(\.0*)?$/', $diff, sprintf('expected %s, got %s', $expected, $actual));
    }
}
