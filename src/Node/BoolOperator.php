<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

enum BoolOperator: string
{
    case And = 'And';
    case Or = 'Or';
}
