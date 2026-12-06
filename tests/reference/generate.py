#!/usr/bin/env python3
"""Generates tests/fixtures/reference.json - expected results computed independently in Python
(exact Fraction arithmetic, Decimal for transcendental functions, native big ints for bit ops).

Run:  python3 tests/reference/generate.py > tests/fixtures/reference.json
Deterministic (fixed seed) - rerunning gives an identical file.
"""
import json
import math
import random
import sys
from decimal import Decimal, localcontext
from fractions import Fraction

random.seed(20260612)
cases = []


def fr_to_str(fr: Fraction) -> str:
    neg = fr < 0
    fr = abs(fr)
    ip, rem = divmod(fr.numerator, fr.denominator)
    s = str(ip)
    if rem:
        digits = []
        d = fr.denominator
        while rem:
            rem *= 10
            digits.append(str(rem // d))
            rem %= d
            assert len(digits) < 5000, "non terminating fraction"
        s += "." + "".join(digits)
    return "-" + s if neg and s != "0" else s


def trunc(fr: Fraction, scale: int) -> Fraction:
    """bcmath style: cut digits beyond `scale`, toward zero."""
    m = 10 ** scale
    n = fr.numerator * m
    q = abs(n) // fr.denominator
    return Fraction(-q if n < 0 else q, m)


def fmt(fr: Fraction, scale=None) -> str:
    return fr_to_str(trunc(fr, scale) if scale is not None else fr)


def val(s: str) -> Fraction:
    return Fraction(Decimal(s))


def to_sci(s: str) -> str:
    d = Decimal(s)
    if d == 0:
        return s
    return format(d.normalize(), "E")  # e.g. 1.2345E+4


def rnd(int_digits=6, frac_digits=6, neg=True, sci=0.08, zero=0.03) -> str:
    if random.random() < zero:
        return random.choice(["0", "0.0", "0.00"])
    ip = random.randint(0, 10 ** random.randint(0, int_digits) - 1)
    fd = random.randint(0, frac_digits)
    s = str(ip)
    if fd:
        s += "." + "".join(random.choice("0123456789") for _ in range(fd))
    if neg and random.random() < 0.4 and Decimal(s) != 0:
        s = "-" + s
    if sci and random.random() < sci:
        s = to_sci(s)
    return s


def nonzero(**kw) -> str:
    while True:
        s = rnd(**kw)
        if val(s) != 0:
            return s


def add(op, args, expected, cmp, **extra):
    cases.append({"op": op, "args": args, "expected": expected, "cmp": cmp, **extra})


def dec_plain(d: Decimal) -> str:
    return format(d, "f")


# ---------------------------------------------------------------- basic arithmetic (exact)
for _ in range(80):
    a, b, s = rnd(25, 20), rnd(25, 20), random.randint(0, 30)
    add("add", [a, b], fmt(val(a) + val(b), s), "exact", scale=s)
    a, b, s = rnd(25, 20), rnd(25, 20), random.randint(0, 30)
    add("sub", [a, b], fmt(val(a) - val(b), s), "exact", scale=s)
    a, b, s = rnd(18, 15), rnd(18, 15), random.randint(0, 40)
    add("mul", [a, b], fmt(val(a) * val(b), s), "exact", scale=s)
    a, b, s = rnd(25, 15), nonzero(int_digits=12, frac_digits=8), random.randint(0, 40)
    add("div", [a, b], fmt(val(a) / val(b), s), "exact", scale=s)

# ---------------------------------------------------------------- pow, integer exponent
for _ in range(60):
    base = rnd(5, 4, sci=0)
    e = random.randint(-8, 20)
    fd = len(base.split(".")[1]) if "." in base else 0
    if val(base) == 0 and e < 0:
        continue
    s = max(fd * abs(e), random.randint(0, 30)) if e >= 0 else random.randint(0, 30)
    add("pow", [base, str(e)], fmt(val(base) ** e, s), "exact", scale=s)

# ---------------------------------------------------------------- pow, fractional exponent (tolerance)
for _ in range(50):
    base = rnd(3, 4, neg=False, sci=0, zero=0)
    while val(base) < Fraction(1, 10):
        base = rnd(3, 4, neg=False, sci=0, zero=0)
    e = rnd(1, 3, sci=0, zero=0)
    if val(e) == 0 or abs(val(e)) > 3:
        continue
    s = random.randint(10, 30)
    with localcontext() as ctx:
        ctx.prec = 100
        exp_ = Decimal(base) ** Decimal(e)
    add("pow", [base, e], dec_plain(exp_), "tol", scale=s, tol=dec_plain(Decimal(2) * Decimal(10) ** -s))
# fractional exponent edge: zero base / unit base
for e in ["0.5", "2.5", "0.001"]:
    add("pow", ["0", e], "0", "tol", scale=20, tol=dec_plain(Decimal(10) ** -18))
    add("pow", ["1", e], "1", "tol", scale=20, tol=dec_plain(Decimal(10) ** -18))

# ---------------------------------------------------------------- sqrt (exact, truncated)
for _ in range(60):
    a, s = rnd(20, 15, neg=False), random.randint(0, 40)
    f = val(a)
    root = math.isqrt(math.floor(f * 10 ** (2 * s)))
    add("sqrt", [a], fr_to_str(Fraction(root, 10 ** s)), "exact", scale=s)

# ---------------------------------------------------------------- exp / log (tolerance)
for _ in range(40):
    x = rnd(2, 12, sci=0, zero=0)
    if abs(val(x)) > 30:
        continue
    with localcontext() as ctx:
        ctx.prec = 150
        r = Decimal(x).exp()
    add("exp", [x], dec_plain(r), "tol", tol=dec_plain(Decimal(10) ** -80))
for _ in range(40):
    x = rnd(12, 12, neg=False, sci=0, zero=0)
    if val(x) <= 0:
        continue
    with localcontext() as ctx:
        ctx.prec = 150
        r = Decimal(x).ln()
    add("log", [x], dec_plain(r), "tol", tol=dec_plain(Decimal(10) ** -80))

# ---------------------------------------------------------------- mod (floor semantics), compare
for _ in range(80):
    a, b = rnd(10, 6), nonzero(int_digits=6, frac_digits=6)
    fa, fb = val(a), val(b)
    s = random.randint(6, 25)
    r = fa - math.floor(fa / fb) * fb
    add("mod", [a, b], fmt(r, s), "exact", scale=s)
for _ in range(60):
    a, b = rnd(10, 8), rnd(10, 8)
    if random.random() < 0.3:
        b = a
    s = random.choice([None, None, 0, 2, 5])
    fa, fb = (val(a), val(b)) if s is None else (trunc(val(a), s), trunc(val(b), s))
    add("compare", [a, b], (fa > fb) - (fa < fb), "int", scale=s)

# ---------------------------------------------------------------- floor / ceil / rounding
for _ in range(60):
    a = rnd(15, 10)
    add("floor", [a], str(math.floor(val(a))), "numeric")
    a = rnd(15, 10)
    add("ceil", [a], str(math.ceil(val(a))), "numeric")


def round_frac(fr: Fraction, p: int, mode: str) -> Fraction:
    scaled = fr * Fraction(10) ** p
    fl = math.floor(scaled)
    diff = scaled - fl
    if mode == "up":      # PositiveInfinity
        r = math.ceil(scaled)
    elif mode == "down":  # NegativeInfinity
        r = fl
    elif mode == "away":
        if diff > Fraction(1, 2) or (diff == Fraction(1, 2) and scaled > 0):
            r = fl + 1
        else:
            r = fl
    else:                 # half even
        if diff > Fraction(1, 2) or (diff == Fraction(1, 2) and fl % 2 == 1):
            r = fl + 1
        else:
            r = fl
    return Fraction(r) / Fraction(10) ** p


for _ in range(50):
    a = rnd(10, 8)
    p = random.randint(-2, 8)
    add("round", [a, str(p)], fr_to_str(round_frac(val(a), p, "away")), "exact")
    add("roundHalfEven", [a, str(p)], fr_to_str(round_frac(val(a), p, "even")), "numeric")
    add("roundUp", [a, str(p)], fr_to_str(round_frac(val(a), p, "up")), "numeric")
    add("roundDown", [a, str(p)], fr_to_str(round_frac(val(a), p, "down")), "numeric")
for a in ["0.5", "1.5", "2.5", "-0.5", "-1.5", "-2.5", "0.125", "0.135"]:
    for p in (0, 2):
        add("round", [a, str(p)], fr_to_str(round_frac(val(a), p, "away")), "exact")
        add("roundHalfEven", [a, str(p)], fr_to_str(round_frac(val(a), p, "even")), "numeric")

# ---------------------------------------------------------------- abs / min / max / scientific input
for _ in range(40):
    a = rnd(15, 10)
    add("abs", [a], fr_to_str(abs(val(a))), "numeric")
    vs = [rnd(10, 6) for _ in range(random.randint(2, 8))]
    add("max", [vs], fr_to_str(max(map(val, vs))), "numeric")
    add("min", [vs], fr_to_str(min(map(val, vs))), "numeric")
for _ in range(40):
    s = to_sci(rnd(10, 8, sci=0, zero=0))
    add("convert", [s], fr_to_str(val(s)), "numeric")

# ---------------------------------------------------------------- factorial, powMod
for n in list(range(0, 25)) + [30, 50, 80, 120]:
    add("fact", [str(n)], str(math.factorial(n)), "exact")
for _ in range(50):
    a = random.randint(0, 10 ** random.randint(1, 30))
    b = random.randint(0, 10 ** random.randint(1, 20))
    m = random.randint(1, 10 ** random.randint(1, 25))
    add("powMod", [str(a), str(b), str(m)], str(pow(a, b, m)), "exact", scale=0)

# ---------------------------------------------------------------- hex / bases
for _ in range(60):
    n = random.randint(0, 10 ** random.randint(1, 50))
    h = format(n, "x")
    add("dechex", [str(n)], h, "exact")
    prefix = random.choice(["", "", "0x"])
    form = h.upper() if random.random() < 0.3 else h
    add("hexdec", [prefix + form], str(n), "exact")
for n in [0, 1, 9, 10, 15, 16, 255, 256, 65535, 65536, 2 ** 64, 2 ** 64 - 1, 10 ** 40]:
    add("dechex", [str(n)], format(n, "x"), "exact")
    add("hexdec", [format(n, "x")], str(n), "exact")


def digits_of(n: int, base: int):
    if n == 0:
        return [0]
    out = []
    while n:
        n, r = divmod(n, base)
        out.append(r)
    return out[::-1]


for _ in range(60):
    n = random.randint(0, 10 ** random.randint(1, 40))
    base = random.choice([2, 3, 8, 10, 16, 36, 64, 128, 255, 256, 256, 256])
    d = digits_of(n, base)
    add("dec2bin", [str(n), base], d, "list")
    add("bin2dec", [d, base], str(n), "exact")

# ---------------------------------------------------------------- bit operations (python ints = infinite two's complement)
for _ in range(120):
    digits = random.choice([1, 2, 3, 6, 12, 25])
    a = random.randint(-10 ** digits, 10 ** digits)
    b = random.randint(-10 ** digits, 10 ** digits)
    add("bitAnd", [str(a), str(b)], str(a & b), "exact")
    add("bitOr", [str(a), str(b)], str(a | b), "exact")
    add("bitXor", [str(a), str(b)], str(a ^ b), "exact")
for a in [-1, 0, 1, -128, 127, 128, -129, 255, 256, -256, -255]:
    for b in [-1, 0, 1, -128, 127, 128, 255, 256, -256]:
        add("bitAnd", [str(a), str(b)], str(a & b), "exact")
        add("bitOr", [str(a), str(b)], str(a | b), "exact")
        add("bitXor", [str(a), str(b)], str(a ^ b), "exact")

# ---------------------------------------------------------------- regression cases for fixed bugs
for n in [-1, -15, -16, -255, -256, -(10 ** 30)]:
    add("dechex", [str(n)], "-" + format(-n, "x"), "exact")
for a in ["15.9", "255.999", "-17.5", "0.7"]:
    n = int(Fraction(Decimal(a)))  # truncates toward zero
    add("dechex", [a], ("-" if n < 0 else "") + format(abs(n), "x"), "exact")
for n in [0, 1, 5, 10, 20]:
    add("fact", [f"{n}.0"], str(math.factorial(n)), "exact")
    add("fact", [f"{n}.000"], str(math.factorial(n)), "exact")
for b, e in [("2", "10.0"), ("3", "4.00"), ("1.5", "3.0"), ("-2", "5.0"), ("10", "-2.0")]:
    s = 20
    add("pow", [b, e], fmt(val(b) ** int(Fraction(Decimal(e))), s), "exact", scale=s)
for m in ["1E3", "1.0E2", "7E1"]:
    a, b = random.randint(2, 10 ** 12), random.randint(0, 10 ** 8)
    add("powMod", [str(a), str(b), m], str(pow(a, b, int(Fraction(Decimal(m))))), "exact", scale=0)
for x in ["1E400", "1.5E500", "7.25E-350", "1E-999", "123456789E450", "1" + "0" * 350, "0." + "0" * 340 + "7"]:
    with localcontext() as ctx:
        ctx.prec = 150
        r = Decimal(x).ln()
    add("log", [x], dec_plain(r), "tol", tol=dec_plain(Decimal(10) ** -80))
for x in ["0.00", "0.000"]:
    add("logZero", [x], "-INF", "exact")

# ================================================================ new methods
def pow10(p: int) -> Fraction:
    return Fraction(10) ** p


def rint(a: int, b: int) -> int:
    return random.randint(a, b)


# ---------------------------------------------------------------- aggregates
for _ in range(40):
    vs = [rnd(10, 6) for _ in range(random.randint(1, 8))]
    fs = [val(v) for v in vs]
    n, s = len(fs), random.randint(0, 25)
    total = sum(fs)
    add("sum", [vs], fr_to_str(total), "exact")
    add("average", [vs], fmt(total / n, s), "numeric", scale=s)
    srt = sorted(fs)
    m = n // 2
    median = srt[m] if n % 2 else fmt((srt[m - 1] + srt[m]) / 2, s)
    add("median", [vs], fr_to_str(median) if n % 2 else median, "numeric", scale=s)
    squares = sum(f * f for f in fs)
    add("variance", [vs, False], fmt((n * squares - total ** 2) / n ** 2, s), "numeric", scale=s)
    if n >= 2:
        add("variance", [vs, True], fmt((n * squares - total ** 2) / (n * (n - 1)), s), "numeric", scale=s)
for _ in range(40):
    x, lo, hi = rnd(8, 4), rnd(8, 4), rnd(8, 4)
    lo, hi = sorted([lo, hi], key=val)
    add("clamp", [x, lo, hi], fr_to_str(min(max(val(x), val(lo)), val(hi))), "numeric")

# ---------------------------------------------------------------- intdiv / divmod / precision rounding
for _ in range(60):
    a, b = rnd(15, 6), nonzero(int_digits=8, frac_digits=4)
    fa, fb = val(a), val(b)
    add("intdiv", [a, b], str(int(fa / fb)), "numeric")
    q = math.floor(fa / fb)
    add("divmod", [a, b], [str(q), fr_to_str(fa - q * fb)], "pair")
for _ in range(50):
    a, p = rnd(12, 10), random.randint(-2, 8)
    f = val(a)
    add("floor", [a, str(p)], fr_to_str(Fraction(math.floor(f * pow10(p))) / pow10(p)), "numeric")
    add("ceil", [a, str(p)], fr_to_str(Fraction(math.ceil(f * pow10(p))) / pow10(p)), "numeric")
    add("truncate", [a, str(p)], fr_to_str(Fraction(int(f * pow10(p))) / pow10(p)), "numeric")


def py_format(fr: Fraction, d: int, dp: str, ts: str) -> str:
    d = max(0, d)
    r = round_frac(fr, d, "away")
    neg = r < 0
    s = fr_to_str(abs(r))
    ip, _, frac = s.partition(".")
    out = f"{int(ip):,}".replace(",", ts) + ((dp + frac.ljust(d, "0")) if d > 0 else "")
    return "-" + out if neg else out


for _ in range(60):
    a, d = rnd(12, 8), random.randint(-1, 6)
    dp, ts = random.choice([(".", ","), (",", "."), (",", " "), (".", "")])
    add("format", [a, str(d), dp, ts], py_format(val(a), d, dp, ts), "exact")

# ---------------------------------------------------------------- predicates and conversions
for _ in range(40):
    a = rnd(10, 4)
    f = val(a)
    add("sign", [a], (f > 0) - (f < 0), "int")
    add("isZero", [a], f == 0, "int")
    add("isNegative", [a], f < 0, "int")
    add("isPositive", [a], f > 0, "int")
    add("isInteger", [a], f.denominator == 1, "int")
for a in ["-0.0000001", "0.0000001", "-0.0", "5.0", "1E3", "-2.5E-3", "12.50"]:
    f = val(a)
    add("sign", [a], (f > 0) - (f < 0), "int")
    add("isInteger", [a], f.denominator == 1, "int")
for _ in range(40):
    a = rnd(10, 0, zero=0.02)
    f = val(a)
    add("isEven", [a], f % 2 == 0, "int")
    add("isOdd", [a], f % 2 == 1, "int")
for a in ["4.0", "7.00", "1E3", "1.5E1", "-3", "0"]:
    add("isEven", [a], val(a) % 2 == 0, "int")
    add("isOdd", [a], val(a) % 2 == 1, "int")
for _ in range(40):
    a = rnd(15, 8)
    add("toInt", [a], str(int(val(a))), "exact")
    add("toFloat", [a], float(Decimal(a)), "float")
for _ in range(40):
    x = random.choice([1, 1e-5, 1e10, 1e-12, 1e20, 123456.789]) * random.uniform(-1, 1)
    add("fromFloat", [repr(x)], fr_to_str(val(repr(x))), "numeric")
for x in [0.1, 0.1 + 0.2, 1e25, -1e-7, 5.0, 0.0]:
    add("fromFloat", [repr(x)], fr_to_str(val(repr(x))), "numeric")

# ---------------------------------------------------------------- integer helpers
for _ in range(80):
    digits = random.choice([1, 2, 4, 8, 15, 30])
    a, b = rint(-10 ** digits, 10 ** digits), rint(-10 ** digits, 10 ** digits)
    if random.random() < 0.1:
        a = 0
    add("gcd", [str(a), str(b)], str(math.gcd(a, b)), "exact")
    add("lcm", [str(a), str(b)], str(abs(math.lcm(a, b))), "exact")
    add("bitNot", [str(a)], str(~a), "exact")
    sh = rint(0, 80)
    add("shiftLeft", [str(a), sh], str(a << sh), "exact")
    add("shiftRight", [str(a), sh], str(a >> sh), "exact")
for a in ["12.0", "1E3", "-8.00"]:
    f = int(val(a))
    add("gcd", [a, "12"], str(math.gcd(f, 12)), "exact")
    add("bitNot", [a], str(~f), "exact")

DIGITS = "0123456789abcdefghijklmnopqrstuvwxyz"


def to_base(n: int, base: int) -> str:
    if n == 0:
        return "0"
    neg, n, out = n < 0, abs(n), ""
    while n:
        n, r = divmod(n, base)
        out = DIGITS[r] + out
    return "-" + out if neg else out


for _ in range(80):
    n = rint(-10 ** rint(1, 40), 10 ** rint(1, 40))
    add("decbin", [str(n)], to_base(n, 2), "exact")
    add("bindec", [to_base(n, 2)], str(n), "exact")
    add("decoct", [str(n)], to_base(n, 8), "exact")
    add("octdec", [to_base(n, 8)], str(n), "exact")
    add("dechex", [str(n)], to_base(n, 16), "exact")
    f, t = rint(2, 36), rint(2, 36)
    src = to_base(n, f)
    add("baseConvert", [src.upper() if random.random() < 0.3 else src, f, t], to_base(n, t), "exact")

# ---------------------------------------------------------------- transcendental oracle (Decimal)
PREC = 220


def D(x) -> Decimal:
    return Decimal(x)


def pi_dec() -> Decimal:
    with localcontext() as ctx:
        ctx.prec = PREC + 40
        three = Decimal(3)
        lasts, t, s, n, na, d, da = 0, three, 3, 1, 0, 0, 24
        while s != lasts:
            lasts = s
            n, na = n + na, na + 8
            d, da = d + da, da + 32
            t = (t * n) / d
            s += t
        return +s


PI = pi_dec()


def reduce_angle(x: Decimal) -> Decimal:
    with localcontext() as ctx:
        ctx.prec = PREC + 40
        two_pi = 2 * PI
        k = (x / two_pi).to_integral_value()
        return x - k * two_pi


def sin_dec(x: Decimal) -> Decimal:
    x = reduce_angle(x)
    with localcontext() as ctx:
        ctx.prec = PREC + 10
        i, lasts, s, fact, num, sign = 1, 0, x, 1, x, 1
        while s != lasts:
            lasts = s
            i += 2
            fact *= i * (i - 1)
            num *= x * x
            sign *= -1
            s += num / fact * sign
        return +s


def cos_dec(x: Decimal) -> Decimal:
    x = reduce_angle(x)
    with localcontext() as ctx:
        ctx.prec = PREC + 10
        i, lasts, s, fact, num, sign = 0, 0, 1, 1, 1, 1
        while s != lasts:
            lasts = s
            i += 2
            fact *= i * (i - 1)
            num *= x * x
            sign *= -1
            s += num / fact * sign
        return +s


def atan_dec(x: Decimal) -> Decimal:
    """Euler's series: atan x = sum 2^(2n) (n!)^2 / (2n+1)! * x^(2n+1) / (1+x^2)^(n+1)."""
    with localcontext() as ctx:
        ctx.prec = PREC + 10
        if x < 0:
            return -atan_dec(-x)
        if x > 1:
            return PI / 2 - atan_dec(1 / x)
        y = x * x / (1 + x * x)
        term = x / (1 + x * x)
        s, n = term, 0
        while True:
            n += 1
            term = term * y * (2 * n) / (2 * n + 1)
            if s + term == s:
                return +s
            s += term


def dec_trunc_str(d: Decimal, scale: int) -> str:
    return fmt(Fraction(d), scale)


def pdec(s: str) -> Decimal:
    with localcontext() as ctx:
        ctx.prec = PREC
        return Decimal(s)


def iroot(a: int, n: int) -> int:
    if a < 2:
        return a
    x = 1 << ((a.bit_length() + n - 1) // n)
    while True:
        y = ((n - 1) * x + a // x ** (n - 1)) // n
        if y >= x:
            return x
        x = y


for s in [0, 1, 5, 20, 50, 80]:
    add("pi", [], dec_trunc_str(PI, s), "exact", scale=s)

for _ in range(50):
    x, s = rnd(3, 10, sci=0, zero=0), random.randint(5, 40)
    add("sin", [x], dec_trunc_str(sin_dec(pdec(x)), s), "exact", scale=s)
    add("cos", [x], dec_trunc_str(cos_dec(pdec(x)), s), "exact", scale=s)
    sn, cs = sin_dec(pdec(x)), cos_dec(pdec(x))
    with localcontext() as ctx:
        ctx.prec = PREC
        add("tan", [x], dec_trunc_str(sn / cs, s), "exact", scale=s)
for x in ["0", "1", "-1", "3.14159265358979", "6.283185307179586", "100", "-100.5", "123456.789", "1000000", "-31415926.5"]:
    s = random.randint(10, 40)
    add("sin", [x], dec_trunc_str(sin_dec(pdec(x)), s), "exact", scale=s)
    add("cos", [x], dec_trunc_str(cos_dec(pdec(x)), s), "exact", scale=s)
for _ in range(50):
    x, s = rnd(4, 10, sci=0, zero=0), random.randint(5, 40)
    add("atan", [x], dec_trunc_str(atan_dec(pdec(x)), s), "exact", scale=s)
for x in ["0", "1", "-1", "0.00000001", "1000000", "-123456.789"]:
    s = random.randint(10, 40)
    add("atan", [x], dec_trunc_str(atan_dec(pdec(x)), s), "exact", scale=s)

# ---------------------------------------------------------------- logarithms / roots / exp with scale
def ln_dec(x: str) -> Decimal:
    with localcontext() as ctx:
        ctx.prec = PREC
        return Decimal(x).ln()


def log_base_str(x: str, base: str, s: int) -> str:
    with localcontext() as ctx:
        ctx.prec = PREC
        q = ln_dec(x) / ln_dec(base)
        q = q.quantize(Decimal("1E-120"))
    return dec_trunc_str(q, s)


for _ in range(40):
    x = rnd(12, 12, neg=False, sci=0, zero=0)
    if val(x) <= 0:
        continue
    s = random.randint(0, 40)
    base = random.choice(["2.5", "7", "0.5", "16", "100", "1.5", "0.01"])
    add("log10", [x], log_base_str(x, "10", s), "exact", scale=s)
    add("log2", [x], log_base_str(x, "2", s), "exact", scale=s)
    add("logBase", [x, base], log_base_str(x, base, s), "exact", scale=s)
    with localcontext() as ctx:
        ctx.prec = PREC
        add("log", [x], dec_trunc_str(Decimal(x).ln(), s), "exact", scale=s)
for x, b in [("1000", "10"), ("8", "2"), ("1", "10"), ("0.001", "10"), ("1024", "2"), ("81", "3"), ("1E30", "10"), ("1E-25", "10")]:
    s = random.randint(0, 30)
    add("logBase", [x, b], log_base_str(x, b, s), "exact", scale=s)
for x in ["1E400", "1.5E500", "7.25E-350", "1E-999", "123456789E450"]:
    s = random.randint(10, 40)
    with localcontext() as ctx:
        ctx.prec = PREC
        add("log", [x], dec_trunc_str(Decimal(x).ln(), s), "exact", scale=s)

for _ in range(50):
    x, s = rnd(2, 8, sci=0, zero=0), random.randint(5, 40)
    if abs(val(x)) > 40:
        continue
    with localcontext() as ctx:
        ctx.prec = PREC
        add("exp", [x], dec_trunc_str(Decimal(x).exp(), s), "exact", scale=s)
for x in ["60", "100", "-100", "300.5", "-300.5", "700", "1000"]:
    with localcontext() as ctx:
        ctx.prec = PREC
        add("exp", [x], dec_plain(Decimal(x).exp()), "rel", scale=20, tol=dec_plain(Decimal(10) ** -25))

for _ in range(60):
    x, n = rnd(12, 8, zero=0.02), rint(1, 9)
    f = val(x)
    if f < 0 and n % 2 == 0:
        continue
    s = random.randint(0, 30)
    root = Fraction(iroot(math.floor(abs(f) * 10 ** (n * s)), n), 10 ** s)
    add("nthRoot", [x, str(n)], fr_to_str(-root if f < 0 else root), "exact", scale=s)
    if n == 3:
        add("cbrt", [x], fr_to_str(-root if f < 0 else root), "exact", scale=s)
for x, n in [("27", 3), ("-27", 3), ("64", 6), ("0.001", 3), ("1E30", 5), ("1024", 10), ("2", 2), ("0", 4), ("1", 7)]:
    s = random.randint(0, 25)
    f = val(x)
    root = Fraction(iroot(math.floor(abs(f) * 10 ** (n * s)), n), 10 ** s)
    add("nthRoot", [x, str(n)], fr_to_str(-root if f < 0 else root), "exact", scale=s)

# log of values close to 1: float log() is written in scientific notation ("9.99995E-6")
for x in ["1.00001", "0.99999999", "1.0000000000000001", "0.9999999999999", "1.5", "1.0000001", "0.99"]:
    with localcontext() as ctx:
        ctx.prec = PREC
        r = Decimal(x).ln()
    s = random.randint(10, 40)
    add("log", [x], dec_trunc_str(r, s), "exact", scale=s)
    add("log", [x], dec_trunc_str(r, 100), "exact")

json.dump(cases, sys.stdout, indent=0, ensure_ascii=True)
sys.stdout.write("\n")
