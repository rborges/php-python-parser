<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class MatchCase extends Node
{
    /**
     * @param list<Stmt> $body
     */
    public function __construct(
        public Pattern $pattern,
        public ?Expr $guard,
        public array $body,
    ) {
    }

    public function kind(): string
    {
        return 'match_case';
    }
}
