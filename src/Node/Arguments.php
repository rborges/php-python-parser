<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class Arguments extends Node
{
    /**
     * @param list<Arg> $posonlyargs
     * @param list<Arg> $args
     * @param list<Arg> $kwonlyargs
     * @param list<?Expr> $kw_defaults
     * @param list<Expr> $defaults
     */
    public function __construct(
        public array $posonlyargs,
        public array $args,
        public ?Arg $vararg,
        public array $kwonlyargs,
        public array $kw_defaults,
        public ?Arg $kwarg,
        public array $defaults,
    ) {
    }

    public function kind(): string
    {
        return 'arguments';
    }
}
