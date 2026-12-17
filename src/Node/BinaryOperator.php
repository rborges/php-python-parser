<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

enum BinaryOperator: string
{
    case Add = 'Add';
    case Sub = 'Sub';
    case Mult = 'Mult';
    case MatMult = 'MatMult';
    case Div = 'Div';
    case Mod = 'Mod';
    case Pow = 'Pow';
    case LShift = 'LShift';
    case RShift = 'RShift';
    case BitOr = 'BitOr';
    case BitXor = 'BitXor';
    case BitAnd = 'BitAnd';
    case FloorDiv = 'FloorDiv';
}
