<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class ImportFrom extends Stmt
{
    /**
     * @param list<Alias> $names
     */
    public function __construct(
        public ?string $module,
        public array $names,
        public int $level,
        public int $is_lazy,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'ImportFrom';
    }
}
