import a.b as c; from . import d; from ... import e; from .... import f
@decorator
def g(x, /, *args: int, k=1, **kw) -> None: ...
x = a + b - c * d / e // f % g @ h ** i << 1 >> 2 & 3 | 4 ^ ~5
x += 1; x -= 1; x *= 1; x /= 1; x //= 1; x %= 1; x @= 1; x **= 1; x <<= 1; x >>= 1; x &= 1; x |= 1; x ^= 1
y = a < b > c <= d >= e == f != g
z = (n := 10)[1:2, ::3]
match = type = case = lazy = _ = 1
