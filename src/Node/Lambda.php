<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class Lambda extends Expr
{
    public function __construct(
        public Arguments $args,
        public Expr $body,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'Lambda';
    }
}
