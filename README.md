# bcmath-extended
[![PHP Tests](https://github.com/krowinski/bcmath-extended/actions/workflows/tests.yml/badge.svg)](https://github.com/krowinski/bcmath-extended/actions/workflows/tests.yml)
[![Code Coverage](https://raw.githubusercontent.com/krowinski/bcmath-extended/master/badge-coverage.svg)](https://github.com/krowinski/bcmath-extended/actions)
[![Latest Stable Version](https://poser.pugx.org/krowinski/bcmath-extended/v/stable)](https://packagist.org/packages/krowinski/bcmath-extended)
[![Total Downloads](https://poser.pugx.org/krowinski/bcmath-extended/downloads)](https://packagist.org/packages/krowinski/bcmath-extended)
[![License](https://poser.pugx.org/krowinski/bcmath-extended/license)](https://packagist.org/packages/krowinski/bcmath-extended)

Extends php BCMath lib for missing functions like abs, min, max, rand, fact, log for big numbers.
Handles scientific notation like 1.0E+35 to be used with BCMath.
Also wraps existing BCMath functions. (more http://php.net/manual/en/book.bc.php)

Installation
===

```sh
composer require krowinski/bcmath-extended
```

Features
===
- config
    - setTrimTrailingZeroes - disable|enable trailing zeros (default trimming is enabled)  
- new tool methods
  - convertToNumber - converts scientific notation, string and int to [BcMath\Number](https://www.php.net/manual/en/class.bcmath-number.php)
    - getScale - gets current global scale 
    - getDecimalsLengthFromNumber - gets amount of decimals 
- new math functions 
    - round, roundDown, roundUp, roundHalfEven, truncate
    - floor, ceil (optional precision, e.g. `floor('1.239', 2)` => 1.23)
    - abs, rand, max, min, clamp
    - sign, isZero, isNegative, isPositive, isInteger, isEven, isOdd
    - sum, average, median, variance (population or sample)
    - exp, log (natural), log10, log2, logBase - optional scale, '-INF' / 'NAN' like before
    - pow (supports fractional), nthRoot, cbrt, sqrt, fact
    - pi, sin, cos, tan, atan (optional scale, any angle)
    - mod (supports fractional + scale)
    - intdiv (truncates like PHP), divmod (floor quotient + remainder, exact)
    - gcd, lcm
    - bitwise operators
        - bitXor, bitOr, bitAnd, bitNot
        - shiftLeft, shiftRight
- conversions
    - hexdec / dechex, bindec / decbin, octdec / decoct, baseConvert (bases 2-36, no float precision limit)
    - bin2dec / dec2bin - byte based, bases 2-256
    - format - like number_format, toInt, toFloat, fromFloat
- proxy for [original functions](https://www.php.net/manual/en/book.bc.php)
- all functions supports scientific notation
- all functions are static, so it can be easily replaced by this lib

Info
===
As of 7.2 float can be passed to bcmod, but they don't return correct values (IMO)

I created bug for this in https://bugs.php.net/bug.php?id=76287, but it was commented as documentation issue not a bug.

```
bcmod() doesn't use floor() but rather truncates towards zero,
which is also defined this way for POSIX fmod(), so that the
result always has the same sign as the dividend.  Therefore, this
is not a bug, but rather a documentation issue.
```

But I still will use floor not truncated for mod in this lib.
