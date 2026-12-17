<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class MatchSequence extends Pattern
{
    /**
     * @param list<Pattern> $patterns
     */
    public function __construct(
        public array $patterns,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'MatchSequence';
    }
}
