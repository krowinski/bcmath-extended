<?php

declare(strict_types=1);

/**
 * Micro-benchmark for BC.
 *
 *   php bench/bench.php                          run all, print table
 *   php bench/bench.php --filter=pow             only scenarios containing "pow"
 *   php bench/bench.php --save=bench/baseline.json
 *   php bench/bench.php --compare=bench/baseline.json [--threshold=10]
 *
 * --compare exits with 1 when any scenario is slower than the baseline by more than threshold %.
 * Result per scenario = median ns/op of 9 batches (each batch >= ~40ms).
 */

use BCMathExtended\BC;

require __DIR__ . '/../vendor/autoload.php';

$opts = getopt('', ['filter::', 'save::', 'compare::', 'threshold::', 'keep']);
$filter = $opts['filter'] ?? null;
$threshold = (float)($opts['threshold'] ?? 10);

BC::setTrimTrailingZeroes(true);
BC::setScale(30);

$list100 = array_map(static fn (int $i): string => (string)(($i * 7919) % 10007) . '.' . ($i % 97), range(1, 100));

$scenarios = [
    'add' => static fn () => BC::add('123456789.123456789', '987654321.987654321', 20),
    'sub' => static fn () => BC::sub('123456789.123456789', '987654321.987654321', 20),
    'mul' => static fn () => BC::mul('123456789.123456789', '987654321.987654321', 20),
    'div' => static fn () => BC::div('1', '3', 50),
    'compare' => static fn () => BC::compare('123456789.123456789', '123456789.123456788'),
    'abs' => static fn () => BC::abs('-123456789.123456789'),
    'convert_plain' => static fn () => BC::convertToNumber('123456.789'),
    'convert_sci' => static fn () => BC::convertToNumber('1.2345E-12'),
    'pow_int' => static fn () => BC::pow('1.0001', 50, 40),
    'pow_frac' => static fn () => BC::pow('2.5', '0.37', 20),
    'sqrt' => static fn () => BC::sqrt('2', 50),
    'exp' => static fn () => BC::exp('3.14159'),
    'log' => static fn () => BC::log('12345.6789'),
    'mod' => static fn () => BC::mod('123456789.987', '7.31', 10),
    'floor' => static fn () => BC::floor('-123456789.987'),
    'ceil' => static fn () => BC::ceil('-123456789.987'),
    'round' => static fn () => BC::round('3.14159265', 4),
    'roundDown' => static fn () => BC::roundDown('1234.123', 2),
    'roundDown_done' => static fn () => BC::roundDown('1234.12', 2),
    'roundUp' => static fn () => BC::roundUp('1234.123', 2),
    'max_100' => static fn () => BC::max($list100),
    'min_100' => static fn () => BC::min($list100),
    'fact_100' => static fn () => BC::fact(100),
    'powMod' => static fn () => BC::powMod('123456789012345678901234567890', '98765432109876543210', '1000000007'),
    'hexdec' => static fn () => BC::hexdec('1f4a9c7d2b8e63a5f01c'),
    'dechex' => static fn () => BC::dechex('123456789012345678901234567890'),
    'dec2bin' => static fn () => BC::dec2bin('123456789012345678901234567890'),
    'bin2dec' => static fn () => BC::bin2dec("\x01\x8e\x9f\x10\x22\x33\x44\x55\x66\x77\x88\x99"),
    'bitAnd' => static fn () => BC::bitAnd('123456789012345678901234567890', '98765432109876543210'),
    'bitOr_neg' => static fn () => BC::bitOr('-123456789012345678901234567890', '98765432109876543210'),
    'bitXor' => static fn () => BC::bitXor('123456789012345678901234567890', '-98765432109876543210'),
    'rand' => static fn () => BC::rand('1', '1000000'),
    'sum_100' => static fn () => BC::sum($list100),
    'average_100' => static fn () => BC::average($list100, 10),
    'median_100' => static fn () => BC::median($list100, 10),
    'variance_100' => static fn () => BC::variance($list100, false, 10),
    'clamp' => static fn () => BC::clamp('15.5', '1', '10'),
    'intdiv' => static fn () => BC::intdiv('123456789.5', '7'),
    'divmod' => static fn () => BC::divmod('-123456789.5', '7'),
    'floor_prec' => static fn () => BC::floor('123.456789', 3),
    'truncate' => static fn () => BC::truncate('-123.456789', 3),
    'format' => static fn () => BC::format('1234567.891', 2),
    'sign' => static fn () => BC::sign('-123.456'),
    'isEven' => static fn () => BC::isEven('123456789012'),
    'gcd' => static fn () => BC::gcd('123456789012345678901234567890', '9876543210987654321'),
    'lcm' => static fn () => BC::lcm('123456789012', '987654321098'),
    'bitNot' => static fn () => BC::bitNot('123456789012345678901234567890'),
    'shiftLeft' => static fn () => BC::shiftLeft('123456789012345678901234567890', 70),
    'shiftRight' => static fn () => BC::shiftRight('-123456789012345678901234567890', 70),
    'decbin' => static fn () => BC::decbin('123456789012345678901234567890'),
    'bindec' => static fn () => BC::bindec('1100011001101110110010000100100010101011110111101010110111'),
    'baseConvert' => static fn () => BC::baseConvert('zz1234567890abcdef', 36, 7),
    'log10' => static fn () => BC::log10('12345.6789', 30),
    'nthRoot' => static fn () => BC::nthRoot('12345.6789', 5, 30),
    'cbrt' => static fn () => BC::cbrt('12345.6789', 30),
    'pi' => static fn () => BC::pi(50),
    'sin' => static fn () => BC::sin('1.2345', 30),
    'cos' => static fn () => BC::cos('1.2345', 30),
    'tan' => static fn () => BC::tan('1.2345', 30),
    'atan' => static fn () => BC::atan('1.2345', 30),
    'exp_scale' => static fn () => BC::exp('3.14159', 30),
    'log_scale' => static fn () => BC::log('12345.6789', 30),
];

function measure(Closure $fn): array
{
    $fn(); // warm-up
    $n = 1;
    while (true) {
        $t = hrtime(true);
        for ($i = 0; $i < $n; ++$i) {
            $fn();
        }
        if (hrtime(true) - $t >= 40_000_000) {
            break;
        }
        $n *= 2;
    }
    $samples = [];
    for ($b = 0; $b < 9; ++$b) {
        gc_collect_cycles();
        $t = hrtime(true);
        for ($i = 0; $i < $n; ++$i) {
            $fn();
        }
        $samples[] = (hrtime(true) - $t) / $n;
    }
    sort($samples);

    return ['median' => $samples[4], 'min' => $samples[0], 'n' => $n];
}

$results = [];
foreach ($scenarios as $name => $fn) {
    if ($filter !== null && !str_contains($name, $filter)) {
        continue;
    }
    $results[$name] = measure($fn);
}

$baseline = isset($opts['compare']) ? json_decode((string)file_get_contents($opts['compare']), true) : null;
$regressions = 0;

printf("PHP %s | %-14s %12s %12s", PHP_VERSION, 'scenario', 'median µs', 'min µs');
echo $baseline ? sprintf(" %12s %8s\n", 'base µs', 'ratio') : "\n";
foreach ($results as $name => $r) {
    printf("%-18s %-14s %12.2f %12.2f", '', $name, $r['median'] / 1000, $r['min'] / 1000);
    if ($baseline && isset($baseline[$name])) {
        $ratio = $r['median'] / $baseline[$name]['median'];
        $flag = $ratio > 1 + $threshold / 100 ? '  SLOWER' : ($ratio < 1 - $threshold / 100 ? '  faster' : '');
        $regressions += $flag === '  SLOWER' ? 1 : 0;
        printf(" %12.2f %7.2fx%s", $baseline[$name]['median'] / 1000, $ratio, $flag);
    }
    echo "\n";
}

if (isset($opts['save'])) {
    $previous = is_file($opts['save']) ? (json_decode((string)file_get_contents($opts['save']), true) ?: []) : [];
    // --keep keeps the stored numbers of scenarios that are already in the file (only adds new ones)
    $merged = isset($opts['keep']) ? array_merge($results, $previous) : array_merge($previous, $results);
    file_put_contents($opts['save'], json_encode($merged, JSON_PRETTY_PRINT) . "\n");
    echo "saved to {$opts['save']}\n";
}

exit($regressions > 0 ? 1 : 0);
