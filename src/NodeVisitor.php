<?php

declare(strict_types=1);

namespace RBorges\PythonParser;

use RBorges\PythonParser\Node\Node;

/** Receives the nodes of a tree from NodeTraverser. */
interface NodeVisitor
{
    /** Called before the children. Return false to skip them; `leave` is called anyway. */
    public function enter(Node $node): bool;

    /** Called after the children. */
    public function leave(Node $node): void;
}
