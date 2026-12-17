<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class Comprehension extends Node
{
    /**
     * @param list<Expr> $ifs
     */
    public function __construct(
        public Expr $target,
        public Expr $iter,
        public array $ifs,
        public int $is_async,
    ) {
    }

    public function kind(): string
    {
        return 'comprehension';
    }
}
