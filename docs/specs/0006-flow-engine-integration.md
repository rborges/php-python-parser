# Spec 0006 — Replacement of the Python reader in Flow Engine

- **Status**: draft
- **Approved by / date**:
- **Affected repository**: `flow-engine` (issue #39)

## Goal

Replace line-by-line reading with the AST, without losing anything that Flow Engine already finds.

## Current behavior

`PythonParser.php` (about 2,700 lines) mixes text reading with call resolution.
`PythonBranchCounter.php` reads the text again to count the branches.

## Design

- The library takes over the reading. Resolution of imports, types, routes and entry points stays in Flow Engine.
- The `FileParser::parse` contract and the format of the ids do not change.
- It uses `parseTolerant`; the errors become `parseDiagnostics`.
- Branch counting uses the same tree, without reading the file again.
- During the transition, `FLOW_ENGINE_PYTHON_READER=line|ast` chooses the reader. The default starts as `line`.
- The reader in use is part of the cache key.

## Stages

1. Add the library and the new reader, off by default.
2. Compare the two readers on real repositories: nodes, edges, routes and unresolved calls.
3. Classify each difference as a gain, a loss or a correction. A loss blocks stage 4.
4. Make `ast` the default.
5. Remove the old reader in the next version.

## Acceptance criteria

- [ ] The current Python tests pass with both readers. An expectation changes only with a justification in the PR.
- [ ] The Python recall benchmark stays at 1.00, with no forbidden edge.
- [ ] No unexplained loss in the comparison of stage 2.
- [ ] The analysis of a Python project without cache takes no more than 1.25 times the current time.
- [ ] The results of the comparison stay out of the repository; only totals go in, without names.

## How to revert

Set `FLOW_ENGINE_PYTHON_READER` back to `line`. After stage 5, go back to the previous version of Flow Engine.

## Out of scope

- The false `safeToRemove` of code at module level: a separate fix, already in the Flow Engine roadmap, which does not
  need to wait for this library.
- TypeScript, Go and Dart.
