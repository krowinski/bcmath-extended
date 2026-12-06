<?php

declare(strict_types=1);

namespace BCMathExtended\Concerns;

use BcMath\Number;
use InvalidArgumentException;

/**
 * Aggregates over lists of numbers. Every list method accepts either an array or - where the method
 * has no trailing parameters (sum) - the values as separate arguments, like max() and min().
 */
trait Statistics
{
    /**
     * @param mixed $values
     */
    public static function sum(...$values): Number
    {
        $sum = new Number(0);
        foreach (static::numbers(static::parseValues($values)) as $number) {
            $sum = $sum->add($number);
        }

        return static::formatTrailingZeroes($sum);
    }

    /**
     * @param array<int|string|float|Number> $values
     */
    public static function average(array $values, ?int $scale = null): Number
    {
        return static::div(static::sum($values), static::nonEmptyCount($values), $scale);
    }

    /**
     * Middle value; for an even count the mean of the two middle values.
     *
     * @param array<int|string|float|Number> $values
     */
    public static function median(array $values, ?int $scale = null): Number
    {
        $numbers = static::numbers($values);
        static::nonEmptyCount($values);
        usort($numbers, static fn (Number $left, Number $right): int => $left->compare($right));

        $middle = intdiv(count($numbers), 2);
        if (count($numbers) % 2 === 1) {
            return static::formatTrailingZeroes($numbers[$middle]);
        }

        return static::div(static::add($numbers[$middle - 1], $numbers[$middle]), 2, $scale);
    }

    /**
     * Population variance, or sample variance (n - 1) with $sample = true.
     * Computed as (n * sum(x^2) - sum(x)^2) / n^2, so the only rounding is the final division.
     *
     * @param array<int|string|float|Number> $values
     */
    public static function variance(array $values, bool $sample = false, ?int $scale = null): Number
    {
        $count = static::nonEmptyCount($values);
        if ($sample && $count < 2) {
            throw new InvalidArgumentException('Sample variance needs at least 2 values');
        }

        $sum = new Number(0);
        $sumOfSquares = new Number(0);
        foreach (static::numbers($values) as $number) {
            $sum = $sum->add($number);
            $sumOfSquares = $sumOfSquares->add($number->mul($number));
        }

        return static::div(
            $sumOfSquares->mul($count)->sub($sum->mul($sum)),
            $sample ? $count * ($count - 1) : $count * $count,
            $scale
        );
    }

    public static function clamp(
        int|string|Number $number,
        int|string|Number $min,
        int|string|Number $max
    ): Number {
        $number = static::convertToNumber($number);
        $min = static::convertToNumber($min);
        $max = static::convertToNumber($max);

        if ($min->compare($max) === static::COMPARE_LEFT_GREATER) {
            throw new InvalidArgumentException('Min can\'t be greater than max');
        }
        if ($number->compare($min) === static::COMPARE_RIGHT_GREATER) {
            return $min;
        }

        return $number->compare($max) === static::COMPARE_LEFT_GREATER ? $max : $number;
    }

    /**
     * @param array<int|string|float|Number> $values
     * @return list<Number>
     */
    protected static function numbers(array $values): array
    {
        $numbers = [];
        foreach ($values as $value) {
            $numbers[] = static::convertToNumber($value instanceof Number ? $value : (string)$value);
        }

        return $numbers;
    }

    /**
     * @param array<int|string|float|Number> $values
     */
    protected static function nonEmptyCount(array $values): int
    {
        if ($values === []) {
            throw new InvalidArgumentException('Values can\'t be empty');
        }

        return count($values);
    }
}
