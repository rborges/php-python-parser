<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class AsyncFunctionDef extends Stmt
{
    /**
     * @param list<Stmt> $body
     * @param list<Expr> $decorator_list
     * @param list<TypeParam> $type_params
     */
    public function __construct(
        public string $name,
        public Arguments $args,
        public array $body,
        public array $decorator_list,
        public ?Expr $returns,
        public ?string $type_comment,
        public array $type_params,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'AsyncFunctionDef';
    }
}
