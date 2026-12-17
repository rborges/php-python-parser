# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the versions follow
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). While the version is `0.x`, a MINOR version may change the
public API.

## [Unreleased]

### Added

- `Parser::parse`: the tree of a Python 3.15 file, with the nodes, fields and positions of Python's `ast` module.
- `Parser::parseTolerant`: the tree of what could be read and the list of syntax errors.
- `Lexer::tokenize`: the tokens, with comments.
- `NodeVisitor` and `NodeTraverser`: walk a tree, with the option to skip the children of a node.
- `NodeDumper`: a tree as JSON.
