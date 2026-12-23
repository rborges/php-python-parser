# Spec 0001 — Scope, public API and package rules

- **Status**: approved
- **Approved by / date**: Rodrigo Borges, 2026-12-17

## Goal

Give PHP tools a reliable reading of Python code: the same tree as Python's `ast` module, with Composer as the only
installation. The first consumer is Flow Engine, which today reads Python line by line with regular expressions.

## Decisions

| Topic | Decision | Reason |
|---|---|---|
| Package | `rodrigoborges/python-parser` | The `rborges` vendor belongs to someone else on Packagist; decided by Rodrigo on 2026-12-23 |
| Namespace | `RBorges\PythonParser` | Avoids collisions with `PythonParser` classes of consumers |
| PHP | `^8.3`, with no extension beyond the default ones and no runtime dependency | Same minimum as Flow Engine |
| Syntax | Python 3.15 grammar | Current stable version; it also reads older Python 3 code |
| Technique | Hand-written recursive descent, with operator precedence | No generator or tables; errors and recovery under control |
| Nodes | Names and fields of `Python.asdl` | Documentation already exists, and the comparison with Python is direct |
| License | MIT | Same as Flow Engine |

## Public API

| Element | Contract |
|---|---|
| `Parser::parse(string $code): Module` | Throws `SyntaxError` at the first error |
| `Parser::parseTolerant(string $code): ParseResult` | Does not throw on a syntax error; returns `module` and `errors` |
| `Lexer::tokenize(string $code): list<Token>` | Tokens, comments included; throws `SyntaxError` |
| `SyntaxError` | Message, line and column |
| `Node\*` | `final readonly` classes, one per ASDL constructor |
| `NodeVisitor`, `NodeTraverser` | Entering and leaving a node, with the option not to go down to the children |
| `NodeDumper` | Deterministic JSON, used in the tests and for debugging |

Anything outside the table is marked `@internal` and may change without notice.

## Rules

- **Position:** line from 1 and column from 0, in UTF-8 bytes, with start and end, as in CPython.
- **Encoding:** UTF-8, with or without BOM, and Latin-1 when declared in the `coding` line. Latin-1 is converted, and
  the positions refer to the converted text. Any other encoding, or invalid UTF-8, is a `SyntaxError`.
- **Security:** the library never runs the code it reads, and opens no file or network connection. Nesting above the
  limit (200 by default) is a `SyntaxError`, not a memory overflow.
- **Version:** SemVer. In `0.x` the API may change in a MINOR version, with an entry in `CHANGELOG.md`.

## Acceptance criteria

- [x] `composer require` installs the library with no additional runtime package.
- [x] The elements of the table exist with those signatures, covered by tests.
- [x] PHPStan at the maximum level, without a baseline.
- [x] An architecture test fails if a new public class is neither in this spec nor marked `@internal`.

## Out of scope

- Python 2.
- Resolving imports, types or who calls whom: that is the consumer's job.
- Generating or rewriting Python code.
- Comments inside the AST: they are only in the tokens.
- Type comments (`# type:`): `type_comment` is omitted and `type_ignores` is empty, as in the default `ast.parse`.
- Warning that a syntax does not exist in a given Python version.

## Open questions

None.
