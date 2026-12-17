<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class TryStar extends Stmt
{
    /**
     * @param list<Stmt> $body
     * @param list<ExceptHandler> $handlers
     * @param list<Stmt> $orelse
     * @param list<Stmt> $finalbody
     */
    public function __construct(
        public array $body,
        public array $handlers,
        public array $orelse,
        public array $finalbody,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'TryStar';
    }
}
