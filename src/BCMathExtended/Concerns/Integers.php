<?php

declare(strict_types=1);

namespace BCMathExtended\Concerns;

use BcMath\Number;
use InvalidArgumentException;

/**
 * Integer helpers: number theory, bit shifts and conversion between positional bases (2..36).
 * Negative numbers get a leading "-" ("-ff"), fractions are truncated toward zero.
 */
trait Integers
{
    private const string RADIX_DIGITS = '0123456789abcdefghijklmnopqrstuvwxyz';

    public static function gcd(int|string|Number $left, int|string|Number $right): Number
    {
        $left = static::abs(static::toIntegerOrFail($left));
        $right = static::abs(static::toIntegerOrFail($right));
        while ($right->compare(0) !== static::COMPARE_EQUAL) {
            [$left, $right] = [$right, $left->mod($right)];
        }

        return $left;
    }

    public static function lcm(int|string|Number $left, int|string|Number $right): Number
    {
        $left = static::toIntegerOrFail($left);
        $right = static::toIntegerOrFail($right);
        if (static::isZero($left) || static::isZero($right)) {
            return new Number(0);
        }

        return static::abs($left->mul($right))->div(static::gcd($left, $right), 0);
    }

    /**
     * Two's complement NOT: -x - 1.
     */
    public static function bitNot(int|string|Number $number): Number
    {
        return (new Number(-1))->sub(static::toIntegerOrFail($number, 'Operand has to be an integer'));
    }

    public static function shiftLeft(int|string|Number $number, int $bits): Number
    {
        return static::toIntegerOrFail($number, 'Operand has to be an integer')->mul(static::powerOfTwo($bits));
    }

    /**
     * Arithmetic shift (rounds toward negative infinity like PHP's >>): -5 >> 1 = -3.
     */
    public static function shiftRight(int|string|Number $number, int $bits): Number
    {
        // x / 2^bits has exactly $bits decimals, so nothing is lost before floor()
        return static::toIntegerOrFail($number, 'Operand has to be an integer')
            ->div(static::powerOfTwo($bits), $bits)
            ->floor();
    }

    protected static function powerOfTwo(int $bits): Number
    {
        if ($bits < 0) {
            throw new InvalidArgumentException('Shift has to be greater than or equal to 0');
        }

        return (new Number(2))->pow($bits);
    }

    public static function dechex(int|string|Number $decimal): string
    {
        return static::toRadix($decimal, 16);
    }

    public static function hexdec(string $hex): string
    {
        return (string)static::fromRadix((string)preg_replace('/^(-?)0x/i', '$1', trim($hex)), 16);
    }

    public static function decbin(int|string|Number $decimal): string
    {
        return static::toRadix($decimal, 2);
    }

    public static function bindec(string $binary): string
    {
        return (string)static::fromRadix($binary, 2);
    }

    public static function decoct(int|string|Number $decimal): string
    {
        return static::toRadix($decimal, 8);
    }

    public static function octdec(string $octal): string
    {
        return (string)static::fromRadix($octal, 8);
    }

    /**
     * Like PHP's base_convert() but without the float precision limit.
     */
    public static function baseConvert(string $number, int $fromBase, int $toBase): string
    {
        return static::toRadix(static::fromRadix($number, $fromBase), $toBase);
    }

    protected static function toRadix(int|string|Number $decimal, int $base): string
    {
        static::assertRadix($base);
        $number = static::convertToNumber($decimal);
        $chunks = static::toChunks($number, $base);

        // every group fits a PHP int, so the native base_convert() is exact
        $text = '';
        $width = static::chunkDigits($base);
        foreach (array_reverse($chunks) as $i => $chunk) {
            $digits = base_convert((string)$chunk, 10, $base);
            $text .= $i === 0 ? $digits : str_pad($digits, $width, '0', STR_PAD_LEFT);
        }

        // no chunks = the value truncates to 0, which has no sign
        return ($chunks !== [] && $number->compare(0) === static::COMPARE_RIGHT_GREATER ? '-' : '') . ($text ?: '0');
    }

    protected static function fromRadix(string $digits, int $base): Number
    {
        static::assertRadix($base);
        $digits = strtolower(trim($digits));
        $negative = str_starts_with($digits, '-');
        if ($negative) {
            $digits = substr($digits, 1);
        }
        if ($digits === '' || strspn($digits, substr(self::RADIX_DIGITS, 0, $base)) !== strlen($digits)) {
            throw new InvalidArgumentException('Invalid digits for base ' . $base);
        }

        $result = new Number(0);
        foreach (str_split($digits, static::chunkDigits($base)) as $part) {
            $result = static::appendChunk($result, (int)base_convert($part, $base, 10), strlen($part), $base);
        }

        return $negative ? $result->mul(-1) : $result;
    }

    protected static function assertRadix(int $base): void
    {
        if ($base < 2 || $base > 36) {
            throw new InvalidArgumentException('Invalid Base: ' . $base);
        }
    }
}
