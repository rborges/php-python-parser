<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

enum ComparisonOperator: string
{
    case Eq = 'Eq';
    case NotEq = 'NotEq';
    case Lt = 'Lt';
    case LtE = 'LtE';
    case Gt = 'Gt';
    case GtE = 'GtE';
    case Is = 'Is';
    case IsNot = 'IsNot';
    case In = 'In';
    case NotIn = 'NotIn';
}
