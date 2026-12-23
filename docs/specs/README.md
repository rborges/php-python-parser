# Specs of php-python-parser

A PHP library that reads Python code and returns the AST, without Python installed.

| Spec | Delivers | Depends on | Version |
|---|---|---|---|
| [0001](0001-scope-and-api.md) | Scope, public API and package rules | – | – |
| [0002](0002-tokenizer.md) | Tokenizer | 0001 | – |
| [0003](0003-parser-and-ast.md) | Parser and AST | 0002 | – |
| [0004](0004-tests-against-python.md) | Tests compared with Python's `ast` | 0001; grows with 0002 and 0003 | – |
| [0005](0005-publication.md) | Publication on GitHub and Packagist | 0002 to 0004 | `0.1.0` |
| [0006](0006-flow-engine-integration.md) | Replacement of the Python reader in Flow Engine | 0005 | `1.0.0` |

Possible statuses: draft, approved, implemented. No spec is implemented before it is approved.

References, in the `3.15` branch of `python/cpython`: `Parser/Python.asdl` (nodes), `Grammar/python.gram` (grammar),
`Grammar/Tokens` (tokens) and the "Lexical analysis" chapter of the Language Reference.
