# Spec 0002 — Tokenizer

- **Status**: implemented on 2026-12-17
- **Approved by / date**: Rodrigo Borges, 2026-12-17

## Goal

Turn the text into tokens with exact positions, solving in one place what most often breaks line-by-line reading:
indentation, strings and expressions over several lines.

## Behavior

- Token types as in `Grammar/Tokens`, plus `COMMENT` and `NL` (a line break with no syntactic value).
- **Indentation:** a stack of levels that emits `INDENT` and `DEDENT`. A tab advances to the next multiple of 8. An
  ambiguous mix of tabs and spaces, or a dedent to a level that does not exist, is an error.
- **Continuation:** inside `()`, `[]` and `{}`, or after `\`, a line break does not end the statement.
- **Strings:** prefixes `r`, `b`, `u`, `f`, `t` and their valid combinations, case-insensitive; single and triple
  quotes.
- **f-strings and t-strings:** `START`, `MIDDLE` and `END` tokens, with the content of `{}` read as code. Accepts
  nesting, reuse of the same quotes, `!r`, `:format`, `{x=}` and `{{`.
- **Numbers:** decimal, `0x`, `0o`, `0b`, floating point, exponent, imaginary and `_` between digits.
- **Names:** Unicode, as in the Language Reference. `match`, `case`, `type`, `lazy` and `_` come out as `NAME`; the
  parser decides their role.
- Accepts `\n`, `\r\n` and `\r`.

## Edge cases

| Input | Result |
|---|---|
| Empty file, or only comments | Valid tokens, no error |
| Last line without a line break | `NEWLINE` and the pending `DEDENT`s are emitted |
| String or bracket without its end | `SyntaxError` at the opening position |
| `def` or `#` inside a string | Part of the string |
| Comment at column 0 inside a block | Does not end the block |
| Null byte | `SyntaxError` |

## Acceptance criteria

- [x] Same tokens as Python 3.15's `tokenize` module (type, text, start and end) on the whole corpus of spec 0004,
      except for format differences listed and justified in the test.
- [x] Each row of the edge case table has a test.
- [x] Time grows linearly: doubling the file takes no more than 2.5 times as long.
- [x] Speed measured and recorded. Initial target, to be confirmed: 100,000 lines per second on PHP 8.3 without JIT.

## Measurements (2026-12-17, PHP 8.3 without JIT, in Docker)

| Corpus | Files compared | Different | Lines per second |
|---|---|---|---|
| Python 3.15.3 standard library | 692 | 0 | 320,000 |
| Python 3.14 standard library, with its tests | 1,845 | 1 (KOI8-R encoding, out of scope) | 255,000 |
| Local corpus | 1,596 | 0 | 205,000 |

No format difference from `tokenize` had to be accepted.

## Out of scope

Tokenizing from a stream and reusing tokens between edits of a file.
