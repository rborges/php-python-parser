<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

/** A whole file. */
final readonly class Module extends Node
{
    /**
     * @param list<Stmt> $body
     * @param list<Node> $type_ignores Always empty, as in `ast.parse` without `type_comments`.
     */
    public function __construct(
        public array $body,
        public array $type_ignores = [],
    ) {
    }

    public function kind(): string
    {
        return 'Module';
    }
}
