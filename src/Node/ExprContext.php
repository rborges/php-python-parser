<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

enum ExprContext: string
{
    case Load = 'Load';
    case Store = 'Store';
    case Del = 'Del';
}
