<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

/**
 * `value` is null for `None`, for `...` and for an integer that does not fit in a PHP int, whose digits are in `raw`.
 * A complex constant has the imaginary part as value. `\N{NAME}` stays as written in strings.
 */
final readonly class Constant extends Expr
{
    public function __construct(
        public ConstantType $type,
        public string|int|float|bool|null $value,
        public string $raw,
        public ?string $kind,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'Constant';
    }
}
