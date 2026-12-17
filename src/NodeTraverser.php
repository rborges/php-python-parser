<?php

declare(strict_types=1);

namespace RBorges\PythonParser;

use RBorges\PythonParser\Node\Node;

/** Walks a tree depth first, with the children in the field order of Python's ast module. */
final class NodeTraverser
{
    public static function traverse(Node $node, NodeVisitor $visitor): void
    {
        if ($visitor->enter($node)) {
            foreach (get_object_vars($node) as $value) {
                foreach (is_array($value) ? $value : [$value] as $child) {
                    if ($child instanceof Node) {
                        self::traverse($child, $visitor);
                    }
                }
            }
        }
        $visitor->leave($node);
    }
}
