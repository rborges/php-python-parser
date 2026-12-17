<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class WithItem extends Node
{
    public function __construct(
        public Expr $context_expr,
        public ?Expr $optional_vars,
    ) {
    }

    public function kind(): string
    {
        return 'withitem';
    }
}
