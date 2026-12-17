<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class MatchMapping extends Pattern
{
    /**
     * @param list<Expr> $keys
     * @param list<Pattern> $patterns
     */
    public function __construct(
        public array $keys,
        public array $patterns,
        public ?string $rest,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'MatchMapping';
    }
}
