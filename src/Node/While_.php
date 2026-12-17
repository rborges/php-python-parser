<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class While_ extends Stmt
{
    /**
     * @param list<Stmt> $body
     * @param list<Stmt> $orelse
     */
    public function __construct(
        public Expr $test,
        public array $body,
        public array $orelse,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'While';
    }
}
