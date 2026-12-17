<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class AsyncWith extends Stmt
{
    /**
     * @param list<WithItem> $items
     * @param list<Stmt> $body
     */
    public function __construct(
        public array $items,
        public array $body,
        public ?string $type_comment,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'AsyncWith';
    }
}
