<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class Match_ extends Stmt
{
    /**
     * @param list<MatchCase> $cases
     */
    public function __construct(
        public Expr $subject,
        public array $cases,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'Match';
    }
}
