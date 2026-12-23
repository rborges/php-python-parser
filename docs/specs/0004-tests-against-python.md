# Spec 0004 — Tests compared with Python's `ast`

- **Status**: implemented on 2026-12-17
- **Approved by / date**: Rodrigo Borges, 2026-12-17

## Goal

Prove that the library reads Python as Python does, without relying on expectations written by hand. Python is used
only in development and in the CI, never in the installation of whoever uses the library.

## How it works

1. A Python script writes the expected results as JSON, with `ast` and `tokenize`, in an exact version of the official
   `python:3.15` Docker image.
2. `NodeDumper` writes the same format from the library.
3. The comparator reports the first different node: file, field, expected and actual.

## Layers

| Layer | Content | When it runs |
|---|---|---|
| Unit | Edge cases of specs 0002 and 0003 | Every push and PR |
| Fixtures | Small files, written for the project, with versioned expected results | Every push and PR, without needing Python |
| Invalid code | Examples that `parse` must reject | Every push and PR |
| Standard library | The `.py` files of the Python 3.15 image | Every push and PR; weekly on `main` |
| Local corpus | Folders given to the `tools/oracle_*.py` scripts | By hand, on the developer's machine |

## Rules

- A file that Python itself rejects is left out of the tree comparison and counted in the report.
- The report always shows how many files were compared. Zero files is a failure.
- **The local corpus is private:** no path, name or excerpt of it goes into the repository, an issue or the CI. A
  defect found there becomes a fixture rewritten with made-up names.
- Files of the standard library are not copied into the repository.
- Expected results are not edited by hand; the script writes them again, and the difference is reviewed in the PR.

## Acceptance criteria

- [x] One local command and the CI run the same comparison (`tools/compare_stdlib.sh`).
- [x] Changing a field or a position on purpose makes the comparison fail.
- [x] The CI runs on PHP 8.3, 8.4 and 8.5 on Linux, and on PHP 8.3 on Windows.
- [x] Line coverage of `src/` of at least 90%.
- [ ] Each fixed defect leaves a fixture that failed before.
