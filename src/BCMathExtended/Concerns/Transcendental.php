<?php

declare(strict_types=1);

namespace BCMathExtended\Concerns;

use BcMath\Number;
use InvalidArgumentException;

/**
 * Logarithms with other bases, roots and trigonometry. Like exp() and log() every method takes an
 * optional $scale (null = DEFAULT_SCALE digits) and computes with guard digits so the last
 * requested digit is right.
 */
trait Transcendental
{
    private static ?Number $piCache = null;
    private static int $piCacheScale = 0;

    public static function log10(int|string|Number $number, ?int $scale = null): string|Number
    {
        return static::logBase($number, 10, $scale);
    }

    public static function log2(int|string|Number $number, ?int $scale = null): string|Number
    {
        return static::logBase($number, 2, $scale);
    }

    /**
     * @return string|Number '-INF' / 'NAN' like log(), otherwise the logarithm
     */
    public static function logBase(int|string|Number $number, int|string|Number $base, ?int $scale = null): string|Number
    {
        $base = static::convertToNumber($base);
        if ($base->compare(0) !== static::COMPARE_LEFT_GREATER || $base->compare(1) === static::COMPARE_EQUAL) {
            throw new InvalidArgumentException('Logarithm base has to be positive and different than 1');
        }

        $work = static::workScale($scale);
        $logarithm = static::log($number, $work);
        if (is_string($logarithm)) {
            return $logarithm;
        }

        return static::finalizeScale(
            $logarithm->div(static::convertToNumber(static::log($base, $work)), $work),
            $scale,
            $work
        );
    }

    /**
     * Real root; odd roots of negative numbers are negative.
     */
    public static function nthRoot(int|string|Number $number, int|string|Number $degree, ?int $scale = null): Number
    {
        $degree = static::toIntegerOrFail($degree);
        if ($degree->compare(1) === static::COMPARE_RIGHT_GREATER) {
            throw new InvalidArgumentException('Root degree has to be a positive integer');
        }

        $number = static::convertToNumber($number);
        $negative = static::isNegative($number);
        if ($negative && static::isEven($degree)) {
            throw new InvalidArgumentException('Even root of a negative number does not exist');
        }
        if (static::isZero($number)) {
            return new Number(0);
        }

        $number = static::abs($number);
        $work = static::workScale($scale);
        $n = (int)(string)$degree;

        // start from exp(ln(x) / n), then polish with Newton: y = ((n - 1) * y + x / y^(n - 1)) / n
        $root = static::expWork(static::convertToNumber(static::log($number, $work))->div($n, $work), $work);
        for ($i = 0; $i < 4; ++$i) {
            $next = $root->mul($n - 1, $work)->add($number->div($root->pow($n - 1, $work), $work), $work)->div($n, $work);
            if ($next->compare($root) === static::COMPARE_EQUAL) {
                break;
            }
            $root = $next;
        }

        $root = static::finalizeScale($root, $scale, $work);

        return $negative ? $root->mul(-1) : $root;
    }

    public static function cbrt(int|string|Number $number, ?int $scale = null): Number
    {
        return static::nthRoot($number, 3, $scale);
    }

    public static function pi(?int $scale = null): Number
    {
        $work = static::workScale($scale);

        return static::finalizeScale(static::piWork($work), $scale, $work);
    }

    public static function sin(int|string|Number $number, ?int $scale = null): Number
    {
        return static::trigonometric($number, $scale, false);
    }

    public static function cos(int|string|Number $number, ?int $scale = null): Number
    {
        return static::trigonometric($number, $scale, true);
    }

    public static function tan(int|string|Number $number, ?int $scale = null): Number
    {
        [$work, $angle] = static::reducedAngle($number, $scale);
        $cosine = static::trigonometricSeries($angle, true, $work);

        // cos never evaluates to exactly 0 at the working scale, so pi/2 gives a huge value, not an error
        return static::finalizeScale(static::trigonometricSeries($angle, false, $work)->div($cosine, $work), $scale, $work);
    }

    public static function atan(int|string|Number $number, ?int $scale = null): Number
    {
        $work = static::workScale($scale);
        $x = static::convertToNumber($number);
        $negative = static::isNegative($x);
        $x = static::abs($x);

        // atan(x) = pi / 2 - atan(1 / x) for x > 1
        $inverted = $x->compare(1) === static::COMPARE_LEFT_GREATER;
        if ($inverted) {
            $x = (new Number(1))->div($x, $work);
        }
        // halving the angle three times makes the series converge fast: atan(x) = 2 * atan(x / (1 + sqrt(1 + x^2)))
        for ($i = 0; $i < 3; ++$i) {
            $x = $x->div($x->mul($x, $work)->add(1)->sqrt($work)->add(1), $work);
        }

        $result = static::atanSeries($x, $work)->mul(8, $work);
        if ($inverted) {
            $result = static::piWork($work)->div(2, $work)->sub($result, $work);
        }

        return static::finalizeScale($negative ? $result->mul(-1) : $result, $scale, $work);
    }

    /**
     * Machin: pi = 16 * atan(1/5) - 4 * atan(1/239), cached for the largest scale asked so far.
     */
    protected static function piWork(int $work): Number
    {
        if (self::$piCache === null || self::$piCacheScale < $work) {
            $one = new Number(1);
            self::$piCache = static::atanSeries($one->div(5, $work), $work)->mul(16, $work)
                ->sub(static::atanSeries($one->div(239, $work), $work)->mul(4, $work), $work);
            self::$piCacheScale = $work;
        }

        return self::$piCache;
    }

    /**
     * atan(x) = x - x^3/3 + x^5/5 - ... for small |x|.
     */
    protected static function atanSeries(Number $x, int $work): Number
    {
        $xSquared = $x->mul($x, $work);
        $power = $x;
        $sum = $x;
        $i = 1;
        do {
            $power = $power->mul($xSquared, $work);
            $term = $power->div(2 * $i + 1, $work);
            $sum = $i % 2 === 1 ? $sum->sub($term, $work) : $sum->add($term, $work);
            ++$i;
        } while ($term->compare(0) !== static::COMPARE_EQUAL);

        return $sum;
    }

    protected static function trigonometric(int|string|Number $number, ?int $scale, bool $cosine): Number
    {
        [$work, $angle] = static::reducedAngle($number, $scale);

        return static::finalizeScale(static::trigonometricSeries($angle, $cosine, $work), $scale, $work);
    }

    /**
     * @return array{int, Number} working scale and the angle reduced to [-pi, pi]
     */
    protected static function reducedAngle(int|string|Number $number, ?int $scale): array
    {
        $angle = static::convertToNumber($number);
        // reducing a big angle cancels its integer digits, so carry that many extra decimals
        $work = static::workScale($scale) + strlen((string)$angle->floor());

        if ($angle->compare(3) === static::COMPARE_LEFT_GREATER || $angle->compare(-3) === static::COMPARE_RIGHT_GREATER) {
            $twoPi = static::piWork($work)->mul(2, $work);
            $angle = $angle->sub($twoPi->mul($angle->div($twoPi, $work)->round(0), $work), $work);
        }

        return [$work, $angle];
    }

    /**
     * Taylor series of sin (x - x^3/3! + ...) or cos (1 - x^2/2! + ...) for |x| <= pi.
     */
    protected static function trigonometricSeries(Number $x, bool $cosine, int $work): Number
    {
        $xSquared = $x->mul($x, $work);
        $term = $cosine ? new Number(1) : $x;
        $sum = $term;
        $n = $cosine ? 0 : 1;
        $subtract = true;
        do {
            $term = $term->mul($xSquared, $work)->div(($n + 1) * ($n + 2), $work);
            $sum = $subtract ? $sum->sub($term, $work) : $sum->add($term, $work);
            $subtract = !$subtract;
            $n += 2;
        } while ($term->compare(0) !== static::COMPARE_EQUAL);

        return $sum;
    }
}
