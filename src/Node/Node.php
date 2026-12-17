<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

/** A node of the tree. Class and field names are the ones of Python's ast module. */
abstract readonly class Node
{
    /** Name of the node in the ast module, such as `Name` or `comprehension`. */
    abstract public function kind(): string;
}
