<?php

declare(strict_types=1);

namespace BCMathExtended;

use BcMath\Number;
use InvalidArgumentException;
use RoundingMode;

class BC
{
    use Concerns\Statistics;
    use Concerns\Integers;
    use Concerns\Transcendental;

    public const int COMPARE_EQUAL = 0;
    public const int COMPARE_LEFT_GREATER = 1;
    public const int COMPARE_RIGHT_GREATER = -1;

    protected const int DEFAULT_SCALE = 100;

    protected const int MAX_BASE = 256;

    protected const string BIT_OPERATOR_AND = 'and';
    protected const string BIT_OPERATOR_OR = 'or';
    protected const string BIT_OPERATOR_XOR = 'xor';

    protected static bool $trimTrailingZeroes = true;
    private static ?int $currentScale = null;
    public static function rand(int|string|Number $min, int|string|Number $max): Number
    {
        if (is_int($min) && is_int($max) && $min <= $max) {
            return new Number(random_int($min, $max));
        }

        $min = static::convertToNumber($min)->ceil();
        $range = static::convertToNumber($max)->floor()->sub($min)->add(1);
        if ($range->compare(0) !== static::COMPARE_LEFT_GREATER) {
            throw new InvalidArgumentException('Max can\'t be less than min');
        }
        if ($range->compare(PHP_INT_MAX) !== static::COMPARE_LEFT_GREATER) {
            return $min->add(random_int(0, (int)(string)$range - 1));
        }

        // enough random digits (+18) to make the modulo bias negligible
        $digits = '';
        for ($i = strlen((string)$range) + 18; $i > 0; $i -= 18) {
            $digits .= str_pad((string)random_int(0, 999999999999999999), 18, '0', STR_PAD_LEFT);
        }

        return (new Number($digits))->mod($range)->add($min);
    }

    public static function convertToNumber(int|string|Number $number): Number
    {
        if ($number instanceof Number) {
            return $number;
        }

        if (is_int($number)) {
            return new Number($number);
        }

        // check if number is in scientific notation, first use stripos as is faster than preg_match
        if (stripos($number, 'E') !== false && preg_match('/(-?(\d+\.)?\d+)E([+-]?)(\d+)/i', $number, $regs)) {
            return static::formatTrailingZeroes(self::expandScientific($regs[1], (int)$regs[4], $regs[3] === '-'));
        }

        // plain decimals (the common case) need no sanitizing
        if ($number !== '-0' && preg_match('/^-?\d+(?:\.\d+)?$/D', $number) === 1) {
            return new Number($number);
        }

        return static::parseToNumber($number);
    }

    /**
     * Moves the decimal point by the exponent. The result has exponent + decimals of the mantissa
     * digits (what the former pow()/mul()/div() based conversion produced), so "5E+3" is "5000.000"
     * until trailing zeros are trimmed.
     */
    private static function expandScientific(string $mantissa, int $exponent, bool $negativeExponent): Number
    {
        [$integer, $fraction] = explode('.', ltrim($mantissa, '-')) + [
            1 => '',
        ];
        $scale = $exponent + strlen($fraction);
        $digits = $integer . $fraction;
        $point = strlen($integer) + ($negativeExponent ? -$exponent : $exponent);

        if ($point <= 0) {
            [$integer, $fraction] = ['0', str_repeat('0', -$point) . $digits];
        } elseif ($point >= strlen($digits)) {
            [$integer, $fraction] = [$digits . str_repeat('0', $point - strlen($digits)), ''];
        } else {
            [$integer, $fraction] = [substr($digits, 0, $point), substr($digits, $point)];
        }

        $integer = ltrim($integer, '0') ?: '0';
        $fraction = str_pad($fraction, $scale, '0');
        $isZero = trim($integer . $fraction, '0') === '';

        return new Number(($mantissa[0] === '-' && !$isZero ? '-' : '') . $integer . ($scale > 0 ? '.' . $fraction : ''));
    }

    public static function getDecimalsLength(int|string|Number $number): int
    {
        if (static::hasDecimalPoint($number)) {
            return strcspn(strrev((string)$number), '.');
        }

        return 0;
    }

    protected static function hasDecimalPoint(int|string|Number $number): bool
    {
        return str_contains((string)$number, '.');
    }

    /**
     * True only when the value has a non-zero fractional part ("5.0" is an integer, "5.1" is not).
     */
    protected static function isFloat(int|string|Number $number): bool
    {
        $number = (string)$number;

        return str_contains($number, '.') && preg_match('/\.\d*[1-9]/', $number) === 1;
    }

    /**
     * Drops a meaningless ".0" tail (callers must already know the value is an integer).
     */
    protected static function toInteger(Number $number): Number
    {
        return static::hasDecimalPoint($number) ? $number->floor() : $number;
    }

    public static function pow(
        int|string|Number $base,
        int|string|Number $exponent,
        ?int $scale = null
    ): Number {
        $base = static::convertToNumber($base);
        $exponent = static::convertToNumber($exponent);

        if (static::isFloat($exponent)) {
            if ($base->compare(0) === static::COMPARE_RIGHT_GREATER) {
                throw new InvalidArgumentException('Base has to be positive for a fractional exponent');
            }
            if (static::isZero($base)) {
                if (static::isNegative($exponent)) {
                    throw new InvalidArgumentException('Division by zero');
                }

                return new Number(0);
            }
            $r = static::powFractional($base, $exponent, self::getScaleForMethod($scale));
        } else {
            $r = $base->pow(static::toInteger($exponent), self::getScaleForMethod($scale));
        }

        return static::formatTrailingZeroes($r);
    }

    protected static function powFractional(
        int|string|Number $base,
        int|string|Number $exponent,
        ?int $scale = null
    ): Number {
        // we need to increased scale to get correct results and avoid rounding error
        $currentScale = $scale ?? static::getScale();
        $increasedScale = $currentScale * 2;

        // add zero to trim scale
        return static::parseToNumber(
            static::add(
                static::exp(static::mul($exponent, static::log($base), $increasedScale)),
                0,
                $currentScale
            )
        );
    }

    public static function getScale(): int
    {
        return bcscale();
    }

    protected static function parseToNumber(int|string|Number $number): Number
    {
        if ($number instanceof Number) {
            return $number;
        }

        // lenient by design (covered by tests): everything except digits, sign and dot is dropped
        $number = str_replace(
            '+',
            '',
            (string)filter_var(
                $number,
                FILTER_SANITIZE_NUMBER_FLOAT,
                FILTER_FLAG_ALLOW_FRACTION
            )
        );
        if ($number === '-0' || !is_numeric($number)) {
            $number = 0;
        }

        return new Number($number);
    }

    public static function add(
        int|string|Number $leftOperand,
        int|string|Number $rightOperand,
        ?int $scale = null
    ): Number {
        $leftOperand = static::convertToNumber($leftOperand);
        $rightOperand = static::convertToNumber($rightOperand);

        $r = $leftOperand->add($rightOperand, self::getScaleForMethod($scale));

        return static::formatTrailingZeroes($r);
    }

    protected static function formatTrailingZeroes(Number $number): Number
    {
        if (self::$trimTrailingZeroes) {
            return static::trimTrailingZeroes($number);
        }

        return $number;
    }

    protected static function trimTrailingZeroes(int|string|Number $number): Number
    {
        $text = (string)$number;

        // nothing to cut: reuse the object instead of parsing the same text again
        if ($number instanceof Number && ($text[-1] !== '0' || !str_contains($text, '.'))) {
            return $number;
        }

        if (static::hasDecimalPoint($text)) {
            $text = rtrim($text, '0');
        }

        return new Number(rtrim($text, '.') ?: '0');
    }

    /**
     * @param int|null $scale digits to keep (null = DEFAULT_SCALE digits)
     */
    public static function exp(int|string|Number $number, ?int $scale = null): Number
    {
        $work = static::workScale($scale);

        return static::finalizeScale(static::expWork($number, $work), $scale, $work);
    }

    /**
     * exp() computed with $work digits, not trimmed.
     */
    protected static function expWork(int|string|Number $number, int $work): Number
    {
        $number = static::convertToNumber($number);
        $size = abs((float)(string)$number);
        if ($size === 0.0) {
            return new Number(1);
        }
        if ($size > 1e6) {
            throw new InvalidArgumentException('Number is too big for exp()');
        }

        // exp(x) = exp(x / 2^k) ^ (2^k): with |x / 2^k| < 1/256 the series needs ~30 terms, not hundreds.
        // Squaring doubles the relative error k times and a big result has integer digits that use
        // up precision, so the guard digits cover both.
        $halvings = max(0, (int)ceil(log($size, 2))) + 8;
        $digits = $work + $halvings + 5 + (static::isNegative($number) ? 0 : (int)($size * 0.4343));

        $reduced = $number->div((new Number(2))->pow($halvings), $digits);
        $sum = new Number(1);
        $term = new Number(1);
        for ($i = 1; ; ++$i) {
            $term = $term->mul($reduced, $digits)->div($i, $digits);
            if ($term->compare(0) === static::COMPARE_EQUAL) {
                break;
            }
            $sum = $sum->add($term);
        }
        for ($i = 0; $i < $halvings; ++$i) {
            $sum = $sum->mul($sum, $digits);
        }

        return $sum;
    }

    /**
     * Scale used internally; guard digits make the last requested digits correct.
     */
    protected static function workScale(?int $scale): int
    {
        return ($scale ?? static::DEFAULT_SCALE) + 20;
    }

    /**
     * Cuts a result computed with guard digits to the requested scale (null = DEFAULT_SCALE digits).
     * Rounding the guard digits away first turns 2.9999...9 into 3.
     */
    protected static function finalizeScale(Number $number, ?int $scale, int $work): Number
    {
        $scale ??= static::DEFAULT_SCALE;

        return self::trimTrailingZeroes($number->round($work - 5)->add(0, $scale));
    }

    public static function mul(
        int|string|Number $leftOperand,
        int|string|Number $rightOperand,
        ?int $scale = null
    ): Number {
        $leftOperand = static::convertToNumber($leftOperand);
        $rightOperand = static::convertToNumber($rightOperand);

        $r = $leftOperand->mul($rightOperand, self::getScaleForMethod($scale));

        return static::formatTrailingZeroes($r);
    }

    public static function div(
        int|string|Number $dividend,
        int|string|Number $divisor,
        ?int $scale = null
    ): Number {
        $divisor = static::convertToNumber($divisor);

        if (static::isZero($divisor)) {
            throw new InvalidArgumentException('Division by zero');
        }

        $r = static::convertToNumber($dividend)->div($divisor, self::getScaleForMethod($scale));

        return static::formatTrailingZeroes($r);
    }

    /**
     * Natural logarithm. Returns '-INF' for 0 and 'NAN' for negative numbers.
     *
     * @param int|null $scale digits to keep (null = DEFAULT_SCALE digits)
     */
    public static function log(int|string|Number $number, ?int $scale = null): string|Number
    {
        $number = static::convertToNumber($number);
        if ($number->compare(0) === static::COMPARE_EQUAL) {
            return '-INF';
        }
        if ($number->compare(0) === static::COMPARE_RIGHT_GREATER) {
            return 'NAN';
        }

        $work = static::workScale($scale);

        // float log() overflows/underflows outside ~1e±300 and exp() loses precision for big
        // arguments, so use ln(x) = ln(x / 10^k) + k * ln(10)
        $k = self::decimalExponent((string)$number);
        if (abs($k) > 20) {
            $shifter = static::pow(10, abs($k), 0);
            $shifted = $k > 0 ? $number->div($shifter, $work) : $number->mul($shifter);
            $ln10 = static::convertToNumber(static::log(10, $work));

            return static::finalizeScale(
                static::convertToNumber(static::log($shifted, $work))->add($ln10->mul($k, $work), $work),
                $scale,
                $work
            );
        }

        $m = (string)log((float)(string)$number);
        $x = $number->div(static::expWork($m, $work), $work)->sub(1, $work);

        $res = new Number(0);
        $pow = new Number(1);

        $i = 1;
        do {
            $pow = $pow->mul($x, $work);
            $sum = $pow->div($i, $work);

            if ($i % 2 === 1) {
                $res = $res->add($sum, $work);
            } else {
                $res = $res->sub($sum, $work);
            }
            ++$i;
        } while ($sum->compare(0, $work));

        return static::finalizeScale($res->add(static::convertToNumber($m), $work), $scale, $work);
    }

    /**
     * floor(log10(x)) for a positive plain decimal string, e.g. "1234.5" => 3, "0.0012" => -3.
     */
    private static function decimalExponent(string $number): int
    {
        if ($number[0] !== '0') {
            return (strpos($number, '.') ?: strlen($number)) - 1;
        }

        return -(strspn($number, '0', 2) + 1);
    }

    public static function compare(
        int|string|Number $leftOperand,
        int|string|Number $rightOperand,
        ?int $scale = null
    ): int {
        $leftOperand = static::convertToNumber($leftOperand);
        $rightOperand = static::convertToNumber($rightOperand);

        return $leftOperand->compare($rightOperand, self::getScaleForMethod($scale));
    }

    public static function sub(
        int|string|Number $leftOperand,
        int|string|Number $rightOperand,
        ?int $scale = null
    ): Number {
        $leftOperand = static::convertToNumber($leftOperand);
        $rightOperand = static::convertToNumber($rightOperand);

        $r = $leftOperand->sub($rightOperand, self::getScaleForMethod($scale));

        return static::formatTrailingZeroes($r);
    }

    public static function sqrt(int|string|Number $number, ?int $scale = null): Number
    {
        $number = static::convertToNumber($number);

        $r = $number->sqrt(self::getScaleForMethod($scale));

        return static::formatTrailingZeroes($r);
    }

    public static function setTrimTrailingZeroes(bool $flag): void
    {
        self::$trimTrailingZeroes = $flag;
    }

    /**
     * @param mixed $values
     */
    public static function max(...$values): null|Number
    {
        return static::extreme($values, static::COMPARE_RIGHT_GREATER);
    }

    /**
     * First value, replaced by every later one that compares to the current result as $replaceWhen.
     *
     * @param array<mixed> $values
     */
    protected static function extreme(array $values, int $replaceWhen): null|Number
    {
        $result = null;
        foreach (static::numbers(static::parseValues($values)) as $number) {
            if ($result === null || $result->compare($number) === $replaceWhen) {
                $result = $number;
            }
        }

        return $result;
    }

    protected static function parseValues(array $values): array
    {
        if (isset($values[0]) && is_array($values[0])) {
            $values = $values[0];
        }

        return $values;
    }

    /**
     * @param mixed $values
     */
    public static function min(...$values): null|Number
    {
        return static::extreme($values, static::COMPARE_LEFT_GREATER);
    }

    public static function powMod(
        int|string|Number $base,
        int|string|Number $exponent,
        int|string|Number $modulus,
        ?int $scale = null
    ): Number {
        $base = static::convertToNumber($base);
        $exponent = static::convertToNumber($exponent);
        $modulus = static::convertToNumber($modulus);

        if (static::isNegative($exponent)) {
            throw new InvalidArgumentException('Exponent can\'t be negative');
        }

        if (static::isZero($modulus)) {
            throw new InvalidArgumentException('Modulus can\'t be zero');
        }

        // bcpowmod don't support floats
        if (static::isFloat($base) || static::isFloat($exponent) || static::isFloat($modulus)) {
            $r = static::mod(
                static::pow(
                    $base,
                    $exponent,
                    self::getScaleForMethod($scale)
                ),
                $modulus,
                self::getScaleForMethod($scale)
            );
        } else {
            $r = static::toInteger($base)->powmod(
                static::toInteger($exponent),
                static::toInteger($modulus),
                self::getScaleForMethod($scale)
            );
        }

        return static::formatTrailingZeroes($r);
    }

    /**
     * -1, 0 or 1. Independent of the current scale ("-0.0000001" is negative).
     */
    public static function sign(int|string|Number $number): int
    {
        $number = (string)static::convertToNumber($number);
        if (strspn($number, '-0.') === strlen($number)) {
            return 0;
        }

        return $number[0] === '-' ? -1 : 1;
    }

    public static function isNegative(int|string|Number $number): bool
    {
        return static::sign($number) < 0;
    }

    public static function isPositive(int|string|Number $number): bool
    {
        return static::sign($number) > 0;
    }

    public static function isZero(int|string|Number $number): bool
    {
        return static::sign($number) === 0;
    }

    /**
     * True for values without a fractional part ("5", "5.0", "1E3").
     */
    public static function isInteger(int|string|Number $number): bool
    {
        return !static::isFloat(static::convertToNumber($number));
    }

    public static function isEven(int|string|Number $number): bool
    {
        return (int)substr((string)static::toIntegerOrFail($number), -1) % 2 === 0;
    }

    public static function isOdd(int|string|Number $number): bool
    {
        return !static::isEven($number);
    }

    protected static function toIntegerOrFail(int|string|Number $number, string $message = 'Number has to be an integer'): Number
    {
        $number = static::convertToNumber($number);
        if (static::isFloat($number)) {
            throw new InvalidArgumentException($message);
        }

        return static::toInteger($number);
    }

    /**
     * $x - floor($x / $y) * $y with the quotient cut to $scale digits first (bcmod gives wrong
     * results for some operands, e.g. bcmod(9.9999E-10, -0.00056, 9) should be -0.000559999).
     * Because of that cut the result depends on the scale for small scales; divmod() does not.
     */
    public static function mod(
        int|string|Number $dividend,
        int|string|Number $divisor,
        ?int $scale = null
    ): Number {
        return static::formatTrailingZeroes(
            static::sub(
                $dividend,
                static::mul(
                    static::floor(
                        static::div(
                            $dividend,
                            $divisor,
                            self::getScaleForMethod($scale)
                        )
                    ),
                    $divisor,
                    self::getScaleForMethod($scale)
                ),
                $scale
            )
        );
    }

    /**
     * Integer division truncated toward zero, like PHP's intdiv() (5.5 / 2 => 2, -5.5 / 2 => -2).
     * Use divmod() for the floor variant that pairs with mod().
     */
    public static function intdiv(int|string|Number $dividend, int|string|Number $divisor): Number
    {
        $divisor = static::convertToNumber($divisor);
        if (static::isZero($divisor)) {
            throw new InvalidArgumentException('Division by zero');
        }

        return static::formatTrailingZeroes(static::convertToNumber($dividend)->div($divisor, 0));
    }

    /**
     * [floor(dividend / divisor), mod(dividend, divisor)] without losing precision
     * (dividend = quotient * divisor + remainder, remainder has the sign of the divisor).
     *
     * @return array{Number, Number}
     */
    public static function divmod(int|string|Number $dividend, int|string|Number $divisor): array
    {
        $dividend = static::convertToNumber($dividend);
        $divisor = static::convertToNumber($divisor);
        if (static::isZero($divisor)) {
            throw new InvalidArgumentException('Division by zero');
        }

        $quotient = $dividend->div($divisor, 0);
        $remainder = $dividend->sub($quotient->mul($divisor));
        if (!static::isZero($remainder) && static::isNegative($remainder) !== static::isNegative($divisor)) {
            $quotient = $quotient->sub(1);
            $remainder = $remainder->add($divisor);
        }

        return [static::formatTrailingZeroes($quotient), static::formatTrailingZeroes($remainder)];
    }

    public static function floor(int|string|Number $number, int $precision = 0): Number
    {
        $number = static::convertToNumber($number);
        if ($precision === 0) {
            return $number->floor();
        }

        return static::formatTrailingZeroes($number->round($precision, RoundingMode::NegativeInfinity));
    }

    /**
     * Cuts digits toward zero: truncate(-1.239, 2) => -1.23.
     */
    public static function truncate(int|string|Number $number, int $precision = 0): Number
    {
        return static::formatTrailingZeroes(static::convertToNumber($number)->round($precision, RoundingMode::TowardsZero));
    }

    public static function fact(int|string|Number $number): Number
    {
        $number = static::toIntegerOrFail($number);

        if (static::isNegative($number)) {
            throw new InvalidArgumentException('Number has to be greater than or equal to 0');
        }

        // multiply plain ints while they fit and touch the big number once per group
        $return = new Number(1);
        $group = 1;
        $limit = (int)(string)$number;
        for ($i = 2; $i <= $limit; ++$i) {
            if ($group > intdiv(PHP_INT_MAX, $i)) {
                $return = $return->mul($group);
                $group = 1;
            }
            $group *= $i;
        }

        return $return->mul($group);
    }

    public static function bitAnd(int|string|Number $leftOperand, int|string|Number $rightOperand): Number
    {
        return static::bitOperatorHelper($leftOperand, $rightOperand, static::BIT_OPERATOR_AND);
    }

    protected static function bitOperatorHelper(
        int|string|Number $leftOperand,
        int|string|Number $rightOperand,
        string $operator
    ): Number {
        $leftOperand = static::toIntegerOrFail($leftOperand, 'Left operator has to be an integer');
        $rightOperand = static::toIntegerOrFail($rightOperand, 'Right operator has to be an integer');

        $leftOperandNegative = static::isNegative($leftOperand);
        $rightOperandNegative = static::isNegative($rightOperand);

        $leftOperand = static::dec2bin((string)static::abs($leftOperand));
        $rightOperand = static::dec2bin((string)static::abs($rightOperand));

        $maxLength = max(strlen($leftOperand), strlen($rightOperand));

        $leftOperand = static::alignBinLength($leftOperand, $maxLength);
        $rightOperand = static::alignBinLength($rightOperand, $maxLength);

        if ($leftOperandNegative) {
            $leftOperand = static::recalculateNegative($leftOperand);
        }
        if ($rightOperandNegative) {
            $rightOperand = static::recalculateNegative($rightOperand);
        }

        $isNegative = false;
        $result = '';
        if (static::BIT_OPERATOR_AND === $operator) {
            $result = $leftOperand & $rightOperand;
            $isNegative = ($leftOperandNegative and $rightOperandNegative);
        } elseif (static::BIT_OPERATOR_OR === $operator) {
            $result = $leftOperand | $rightOperand;
            $isNegative = ($leftOperandNegative or $rightOperandNegative);
        } elseif (static::BIT_OPERATOR_XOR === $operator) {
            $result = $leftOperand ^ $rightOperand;
            $isNegative = ($leftOperandNegative xor $rightOperandNegative);
        }

        if ($isNegative) {
            $result = static::recalculateNegative($result);
        }

        $result = static::bin2dec($result);

        return new Number($isNegative ? '-' . $result : $result);
    }

    /**
     * One byte (chr of the digit value) per digit of $base, most significant first.
     */
    public static function dec2bin(string $number, int $base = self::MAX_BASE): string
    {
        return implode('', array_map('chr', static::toDigits($number, $base)));
    }

    /**
     * Digit values of a non-negative integer in $base (2..MAX_BASE), most significant first.
     *
     * @return non-empty-list<int>
     */
    protected static function toDigits(int|string|Number $decimal, int $base): array
    {
        $digits = [];
        $width = static::chunkDigits($base);
        foreach (static::toChunks($decimal, $base) as $rest) {
            for ($i = $width; $i > 0; --$i) {
                $digits[] = $rest % $base;
                $rest = intdiv($rest, $base);
            }
        }
        while (count($digits) > 1 && end($digits) === 0) {
            array_pop($digits);
        }

        return array_reverse($digits) ?: [0];
    }

    /**
     * |integer part| split into groups of chunkDigits($base) digits, each group as a PHP int,
     * least significant group first (empty for 0).
     *
     * @return list<int>
     */
    protected static function toChunks(int|string|Number $decimal, int $base): array
    {
        $number = static::abs(static::convertToNumber($decimal)->round(0, RoundingMode::TowardsZero));
        // base^digits <= 2^52, so it is a plain int
        $divisor = new Number($base ** static::chunkDigits($base));

        $chunks = [];
        while ($number->compare(0) === static::COMPARE_LEFT_GREATER) {
            [$number, $rest] = $number->divmod($divisor);
            $chunks[] = (int)(string)$rest;
        }

        return $chunks;
    }

    /**
     * $result * base^$length + $value, i.e. appends a group of $length digits.
     */
    protected static function appendChunk(Number $result, int $value, int $length, int $base): Number
    {
        // $length <= chunkDigits($base), so base^length is a plain int
        return $result->mul($base ** $length)->add($value);
    }

    /**
     * Inverse of toDigits(); digits may exceed $base - 1 (they are weighted, not validated).
     *
     * @param list<int> $digits
     */
    protected static function fromDigits(array $digits, int $base): Number
    {
        $result = new Number(0);
        foreach (array_chunk($digits, static::chunkDigits($base)) as $part) {
            $value = 0;
            foreach ($part as $digit) {
                $value = $value * $base + $digit;
            }
            $result = static::appendChunk($result, $value, count($part), $base);
        }

        return $result;
    }

    /**
     * How many digits of $base fit into 2^52, so a group of them is an exact PHP int.
     *
     * @return positive-int
     */
    protected static function chunkDigits(int $base): int
    {
        if ($base < 2 || $base > static::MAX_BASE) {
            throw new InvalidArgumentException('Invalid Base: ' . $base);
        }

        return max(1, intdiv(52, (int)ceil(log($base, 2))));
    }

    public static function setScale(int $scale): void
    {
        bcscale($scale);
        self::$currentScale = $scale;
    }

    protected static function getScaleForMethod(?int $scale): ?int
    {
        if ($scale !== null) {
            return $scale;
        }

        return self::$currentScale;
    }

    public static function abs(int|string|Number $number): Number
    {
        $number = static::convertToNumber($number);

        $string = (string)$number;

        return $string[0] === '-' ? new Number(substr($string, 1)) : $number;
    }

    protected static function alignBinLength(string $string, int $length): string
    {
        return str_pad($string, $length, chr(0), STR_PAD_LEFT);
    }

    protected static function recalculateNegative(string $number): string
    {
        $xor = str_repeat(chr(static::MAX_BASE - 1), strlen($number));
        $number ^= $xor;
        for ($i = strlen($number) - 1; $i >= 0; --$i) {
            $byte = ord($number[$i]) + 1;
            $number[$i] = chr($byte % static::MAX_BASE);
            if ($byte !== static::MAX_BASE) {
                return $number;
            }
        }

        // carry out of the most significant byte (e.g. magnitude 256 = 0x01 0x00)
        return chr(1) . $number;
    }

    public static function bin2dec(int|string|Number $binary, int $base = self::MAX_BASE): string
    {
        $bytes = (string)$binary;

        return (string)static::fromDigits(array_map('ord', str_split($bytes)), $base);
    }

    public static function bitOr(int|string|Number $leftOperand, int|string|Number $rightOperand): Number
    {
        return static::bitOperatorHelper($leftOperand, $rightOperand, static::BIT_OPERATOR_OR);
    }

    public static function bitXor(int|string|Number $leftOperand, int|string|Number $rightOperand): Number
    {
        return static::bitOperatorHelper($leftOperand, $rightOperand, static::BIT_OPERATOR_XOR);
    }

    public static function roundHalfEven(int|string|Number $number, int $precision = 0): Number
    {
        return static::convertToNumber($number)->round($precision, RoundingMode::HalfEven);
    }

    public static function round(
        int|string|Number $number,
        int $precision = 0,
        RoundingMode $mode = RoundingMode::HalfAwayFromZero
    ): Number {
        return static::formatTrailingZeroes(static::convertToNumber($number)->round($precision, $mode));
    }

    public static function roundUp(int|string|Number $number, int $precision = 0): Number
    {
        return static::convertToNumber($number)->round($precision, RoundingMode::PositiveInfinity);
    }

    public static function ceil(int|string|Number $number, int $precision = 0): Number
    {
        $number = static::convertToNumber($number);
        if ($precision === 0) {
            return $number->ceil();
        }

        return static::formatTrailingZeroes($number->round($precision, RoundingMode::PositiveInfinity));
    }

    /**
     * Like number_format(): rounds half away from zero and groups thousands.
     */
    public static function format(
        int|string|Number $number,
        int $decimals = 0,
        string $decimalSeparator = '.',
        string $thousandsSeparator = ','
    ): string {
        $decimals = max(0, $decimals);
        $rounded = static::convertToNumber($number)->round($decimals);
        [$integer, $fraction] = explode('.', ltrim((string)$rounded, '-')) + [
            1 => '',
        ];

        $result = strrev(implode($thousandsSeparator, str_split(strrev($integer), 3)));
        if ($decimals > 0) {
            $result .= $decimalSeparator . str_pad($fraction, $decimals, '0');
        }

        return static::isNegative($rounded) ? '-' . $result : $result;
    }

    public static function toFloat(int|string|Number $number): float
    {
        return (float)(string)static::convertToNumber($number);
    }

    /**
     * Truncates toward zero; throws when the value does not fit into a PHP int.
     */
    public static function toInt(int|string|Number $number): int
    {
        $integer = static::convertToNumber($number)->round(0, RoundingMode::TowardsZero);
        if ($integer->compare(PHP_INT_MAX) === static::COMPARE_LEFT_GREATER
            || $integer->compare(PHP_INT_MIN) === static::COMPARE_RIGHT_GREATER) {
            throw new InvalidArgumentException('Number is out of the integer range');
        }

        return (int)(string)$integer;
    }

    /**
     * Shortest representation that round-trips (0.1 => "0.1", not 0.1000000000000000055...).
     */
    public static function fromFloat(float $number): Number
    {
        if (!is_finite($number)) {
            throw new InvalidArgumentException('Number has to be finite');
        }

        return static::convertToNumber(var_export($number, true));
    }

    public static function roundDown(int|string|Number $number, int $precision = 0): Number
    {
        return static::convertToNumber($number)->round($precision, RoundingMode::NegativeInfinity);
    }
}
