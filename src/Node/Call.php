<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class Call extends Expr
{
    /**
     * @param list<Expr> $args
     * @param list<Keyword> $keywords
     */
    public function __construct(
        public Expr $func,
        public array $args,
        public array $keywords,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'Call';
    }
}
