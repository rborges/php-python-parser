<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class MatchClass extends Pattern
{
    /**
     * @param list<Pattern> $patterns
     * @param list<string> $kwd_attrs
     * @param list<Pattern> $kwd_patterns
     */
    public function __construct(
        public Expr $cls,
        public array $patterns,
        public array $kwd_attrs,
        public array $kwd_patterns,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'MatchClass';
    }
}
