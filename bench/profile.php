<?php

declare(strict_types=1);

/**
 * Finds hot spots with Xdebug's profiler (self time per function).
 *
 *   php bench/profile.php <scenario> [iterations]
 *
 * Re-runs itself with Xdebug enabled, then summarizes the cachegrind file.
 */

use BCMathExtended\BC;

require __DIR__ . '/../vendor/autoload.php';

$name = $argv[1] ?? 'log';
$n = (int)($argv[2] ?? 300);
$list = array_map(static fn (int $i): string => (string)(($i * 7919) % 10007), range(1, 100));
$calls = [
    'exp' => static fn () => BC::exp('3.14159'),
    'log' => static fn () => BC::log('12345.6789'),
    'pow_frac' => static fn () => BC::pow('2.5', '0.37', 20),
    'sin' => static fn () => BC::sin('1.2345', 30),
    'atan' => static fn () => BC::atan('1.2345', 30),
    'nthRoot' => static fn () => BC::nthRoot('12345.6789', 5, 30),
    'bitAnd' => static fn () => BC::bitAnd('123456789012345678901234567890', '98765432109876543210'),
    'median' => static fn () => BC::median($list, 10),
    'max' => static fn () => BC::max($list),
    'decbin' => static fn () => BC::decbin('123456789012345678901234567890'),
    'add' => static fn () => BC::add('123456789.123456789', '987654321.987654321', 20),
    'compare' => static fn () => BC::compare('123456789.123456789', '123456789.123456788'),
    'sum' => static fn () => BC::sum($list),
    'divmod' => static fn () => BC::divmod('-123456789.5', '7'),
];

if (!extension_loaded('xdebug')) {
    $dir = sys_get_temp_dir() . '/prof';
    @mkdir($dir);
    array_map('unlink', glob($dir . '/*') ?: []);
    passthru(sprintf(
        '%s -d zend_extension=xdebug -d xdebug.mode=profile -d xdebug.output_dir=%s %s %s %d',
        PHP_BINARY, $dir, escapeshellarg(__FILE__), escapeshellarg($name), $n
    ));
    $file = (glob($dir . '/*') ?: [''])[0];
    $names = [];
    $self = [];
    $current = '';
    $skip = false;
    $handle = fopen($file, "r");
    while (($line = fgets($handle)) !== false) {
        $line = rtrim($line);
        if (str_starts_with($line, 'fn=')) {
            preg_match('/^fn=\((\d+)\)(?: (.*))?$/', $line, $m);
            $names[$m[1]] = $m[2] ?? ($names[$m[1]] ?? '?');
            $current = $names[$m[1]];
            $skip = false;
        } elseif (str_starts_with($line, 'calls=')) {
            $skip = true; // the next cost line is inclusive time of the callee, not self time
        } elseif (preg_match('/^\d+ (\d+) -?\d+$/', $line, $m)) {
            if ($skip) {
                $skip = false;
            } else {
                $self[$current] = ($self[$current] ?? 0) + (int)$m[1];
            }
        }
    }
    arsort($self);
    $total = array_sum($self) ?: 1;
    printf("self time for '%s' x%d:\n", $name, $n);
    foreach (array_slice($self, 0, 12, true) as $fn => $t) {
        printf("%5.1f%%  %s\n", 100 * $t / $total, $fn);
    }
    exit(0);
}

BC::setTrimTrailingZeroes(true);
BC::setScale(30);
$fn = $calls[$name] ?? throw new InvalidArgumentException('Unknown scenario ' . $name);
for ($i = 0; $i < $n; ++$i) {
    $fn();
}
