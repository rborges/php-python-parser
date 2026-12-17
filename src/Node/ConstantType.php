<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

enum ConstantType: string
{
    case None = 'None';
    case Bool = 'bool';
    case Int = 'int';
    case Float = 'float';
    case Complex = 'complex';
    case Str = 'str';
    case Bytes = 'bytes';
    case Ellipsis = 'Ellipsis';
}
