# Spec 0003 — Parser and AST

- **Status**: implemented on 2026-12-17
- **Approved by / date**: Rodrigo Borges, 2026-12-17

## Goal

Produce, from the tokens, the same tree as `ast.parse` in Python 3.15.

## Stages, in order

All done on 2026-12-17, each with its own tests.

1. **Expressions:** names, literals, operators, chained comparison, calls, attributes, subscripts, collections,
   comprehensions, `lambda`, conditional expression, `:=`, `await`, `yield`.
2. **Simple statements:** assignments, annotations, `import` (including `lazy`), `return`, `raise`, `assert`, `del`,
   `global`, `nonlocal`, `type`.
3. **Blocks:** `def`, `class`, decorators, parameters (`/`, `*`, `**`), type parameters, `if`, `for`, `while`, `with`,
   `try`, `except*` and the `async` forms.
4. **`match`** and all the patterns.
5. **f-strings and t-strings** as nodes, with implicit concatenation.
6. **Tolerant mode.**

## Rules

- **Nodes:** every type reachable from `Module` in `Python.asdl`. `Interactive`, `Expression` and `FunctionType` are
  left out, because they belong to other modes of `ast.parse`.
- **Context:** `Name`, `Attribute`, `Subscript`, `Starred`, `List` and `Tuple` carry `Load`, `Store` or `Del`.
- **Constants:** keep the value and the original text. An integer that does not fit in a PHP `int` keeps only the text.
- **Contextual words:** `match`, `case`, `type` and `lazy` are still valid as names (`match = 1`, `type(x)`).
- **Two accepted differences**, because solving them would require the complete Unicode table in the package:
  `\N{NAME}` stays as written in the value of the string, without checking that the name exists, and names are not
  normalized (Python treats `ª` as `a`).
- **Name that differs from the ASDL:** the `Expr` statement is the `ExprStmt` class, because `Expr` is the base of the
  expressions. `kind()` and `NodeDumper` still return `Expr`.
- **`from __future__ import barry_as_FLUFL`** (a CPython joke that replaces `!=` with `<>`) does not change the syntax.
- **Invalid target** (`f() = 1`, `del 1`) is a `SyntaxError`.
- **Errors that `ast.parse` does not report either**, such as `return` outside a function, are not checked.

## Tolerant mode

- On an error in a statement, it records the error, skips to the next logical line of the same block and goes on. In a
  line with `;`, the whole line is left out.
- An error in the header of a block discards the whole block, with its `elif`, `else`, `except`, `finally` and `case`.
- A block whose statements all have errors stays in the tree, with an empty body.
- A tokenizer error (a string or bracket without its end) ends the reading and keeps what came before.
- It never makes up a node to complete broken code.
- On valid code, the tree is identical to the one from `parse`.

## Acceptance criteria

- [x] Tree and positions identical to Python's on 100% of the corpus files that Python 3.15 accepts, except for the
      accepted differences in "Rules" and the encodings outside spec 0001.
- [x] Every node type of the "Nodes" rule appears in at least one versioned fixture.
- [x] Every example in the list of invalid code is rejected by `parse`, with the right line.
- [x] A file with a broken function between two valid ones returns the two valid ones and one error.
- [x] An expression with 10,000 nested parentheses returns a `SyntaxError`, without killing the process.
- [x] Speed and memory measured and recorded. Target: 30,000 lines per second, tokenizer included.

## Measurements (2026-12-17, PHP 8.3 without JIT, in Docker)

### Stage 1

| Expressions compared | Count | Different | Lines per second |
|---|---|---|---|
| Python 3.15.3 standard library | 94,373 | 0 | 110,000 |
| Python 3.14 standard library, with its tests | 288,503 | 0 | 89,000 |
| Local corpus | 38,843 | 0 | 66,000 |
| Randomly changed, valid and invalid | 60,031 | 0 | – |

Expressions with f-strings or t-strings were left out until stage 5. On randomly changed code, the library must also
reject everything that Python rejects.

### Stage 2

| Simple statements compared | Count | Different | Lines per second |
|---|---|---|---|
| Python 3.15.3 standard library | 74,637 | 0 | 67,000 |
| Python 3.14 standard library, with its tests | 252,779 | 0 | 51,000 |
| Local corpus | 31,125 | 0 | 36,000 |
| Randomly changed (98,612 valid and 181,336 invalid) | 279,948 | 0 | – |

Each statement was read on its own, as a file. Whole files are compared from stage 3 on.

### Stage 3

| Compared | Count | Different | Lines per second |
|---|---|---|---|
| Whole files of the Python 3.15.3 standard library and fixtures | 418 | 0 | 101,000 |
| Randomly changed blocks (4,795 valid and 29,537 invalid) | 34,332 | 0 | – |

Left out: 285 files with f-strings, 2 with `match` and 1 with a normalized name (NFKC).

### Stage 4

| Compared | Count | Different |
|---|---|---|
| Whole files of the standard library and fixtures, now with `match` | 420 | 0 |
| Randomly changed `match` (2,457 valid and 24,460 invalid) | 26,917 | 0 |
| Randomly changed blocks of the fixtures (2,910 valid and 21,187 invalid) | 24,097 | 0 |

### Stage 5

| Whole files compared | Count | Different | Lines per second |
|---|---|---|---|
| Python 3.15.3 standard library and fixtures | 705 | 0 | 106,000 |
| Python 3.14 standard library, with its tests | 1,842 | 0 | 80,000 |
| Local corpus | 1,596 | 0 | 67,000 |

| Randomly changed snippets | Count | Different |
|---|---|---|
| Blocks of the standard library (12,949 valid and 79,753 invalid) | 92,702 | 0 |
| Statements of the standard library (93,184 valid and 123,973 invalid) | 217,157 | 0 |
| f-strings and t-strings of the fixtures (6,099 valid and 36,080 invalid) | 42,179 | 2, from a `\N{NAME}` that does not exist |

Left out: 3 files with a normalized name (NFKC) and 5 in an encoding that the library does not read.

### Stage 6

| Check | Count | Failures |
|---|---|---|
| Valid files: same tree as `parse`, no errors | 705 | 0 |
| Randomly changed code: reports an error only when Python rejects it, and never hangs | 143,716 | 0 |
| File with one broken statement: one error and the rest of the tree unchanged | 3,134 | 0 |

Memory on the longest code of the standard library (`_pydecimal.py`, 6,515 lines): peak of 11 MB, 6 MB of it the tree.

## Out of scope

Error messages identical to CPython's, symbol table and scope analysis.
