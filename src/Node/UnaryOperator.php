<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

enum UnaryOperator: string
{
    case Invert = 'Invert';
    case Not = 'Not';
    case UAdd = 'UAdd';
    case USub = 'USub';
}
