# Python parser for PHP

[![CI](https://github.com/rborges/php-python-parser/actions/workflows/ci.yml/badge.svg)](https://github.com/rborges/php-python-parser/actions/workflows/ci.yml)

Reads Python 3 source in PHP and returns the same tree as Python's [`ast`](https://docs.python.org/3/library/ast.html)
module. Python does not need to be installed, and the code is never run.

## Installation

```
composer require rodrigoborges/python-parser
```

Needs PHP 8.3 or later. There are no other dependencies.

## Usage

```php
<?php

require 'vendor/autoload.php';

use RBorges\PythonParser\Node\FunctionDef;
use RBorges\PythonParser\Node\Node;
use RBorges\PythonParser\NodeTraverser;
use RBorges\PythonParser\NodeVisitor;
use RBorges\PythonParser\Parser;

$module = Parser::parse(<<<'PYTHON'
    class Greeter:
        def hello(self, name: str) -> str:
            return f"Hello, {name}"
    PYTHON);

NodeTraverser::traverse($module, new class implements NodeVisitor {
    public function enter(Node $node): bool
    {
        if ($node instanceof FunctionDef) {
            echo "{$node->name} at line {$node->lineno}\n"; // hello at line 2
        }

        return true; // false skips the children
    }

    public function leave(Node $node): void
    {
    }
});
```

| Call | Result |
|---|---|
| `Parser::parse($code)` | The `Module`. Throws `SyntaxError` at the first error |
| `Parser::parseTolerant($code)` | `module` with what could be read, and `errors`. Does not throw |
| `Lexer::tokenize($code)` | The tokens of the `tokenize` module, comments included |
| `NodeTraverser::traverse($node, $visitor)` | Walks the tree, entering and leaving each node |
| `NodeDumper::dump($node)` | The tree as JSON |

Nodes are in `RBorges\PythonParser\Node`, with the class and field names of `ast`. PHP reserved words get an
underscore, such as `If_` and `Return_`, and the `Expr` statement is `ExprStmt`; `kind()` returns Python's name.
Lines start at 1 and columns at 0, in UTF-8 bytes, as in `ast`.

Classes marked `@internal` may change without notice.

## How it is checked

The syntax is the one of Python 3.15. On every change, the CI compares tokens, trees and positions with the ones from
Python itself, on the whole standard library, with no difference. It reads about 100,000 lines per second.

## Limits

- Files must be in UTF-8, or in Latin-1 with a `coding` line.
- `\N{NAME}` stays as written in the value of a string, and the name is not checked.
- Names are not normalized: Python treats `ª` as `a`, this library does not.
- Integers that do not fit in a PHP `int` have a `null` value; the digits are in `raw`.
- Nesting is limited, as in Python. Code beyond the limit is a `SyntaxError`.
- Type comments (`# type:`) are ignored, as `ast.parse` does by default.
- Python 2 is not supported.

## Versions

[Semantic Versioning](https://semver.org). While the version is `0.x`, a MINOR version may change the public API. See
the [changelog](CHANGELOG.md).

## License

[MIT](LICENSE)
