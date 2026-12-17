<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class DictComp extends Expr
{
    /**
     * @param list<Comprehension> $generators
     */
    public function __construct(
        public Expr $key,
        public ?Expr $value,
        public array $generators,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'DictComp';
    }
}
