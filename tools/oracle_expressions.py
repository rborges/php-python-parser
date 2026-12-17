"""Writes one JSON line per distinct expression found in Python files, with its tree.

Usage: python oracle_expressions.py OUTPUT ROOT [ROOT...]
Line: {"code", "tree"}. Each expression goes in parentheses, so that it can span lines.
Left out, and counted: f-strings and t-strings (not parsed yet) and names that Python rewrites with NFKC.
"""
import ast
import json
import os
import sys
import tokenize
import unicodedata
import warnings

from oracle_tokens import files
from oracle_trees import dump


def outermost(tree):
    pending = [tree]
    while pending:
        node = pending.pop()
        if isinstance(node, ast.expr):
            yield node
        else:
            pending.extend(ast.iter_child_nodes(node))


def segment(node, lines):
    selected = lines[node.lineno - 1:node.end_lineno]
    selected[-1] = selected[-1][:node.end_col_offset]
    selected[0] = selected[0][node.col_offset:]
    return b"\n".join(selected).decode()


def main():
    warnings.simplefilter("ignore")
    sys.setrecursionlimit(10000)
    seen, strings, normalized = set(), 0, 0
    with open(sys.argv[1], "w", encoding="utf-8", newline="\n") as out:
        for root in sys.argv[2:]:
            for path in files(root):
                try:
                    with tokenize.open(path) as handle:
                        source = handle.read()
                    tree = ast.parse(source)
                except (SyntaxError, ValueError):
                    continue
                lines = source.encode("utf-8", "surrogatepass").split(b"\n")
                for node in outermost(tree):
                    code = f"({segment(node, lines)}\n)\n"
                    if code in seen:
                        continue
                    seen.add(code)
                    try:
                        expression = ast.parse(code, mode="eval").body
                    except SyntaxError:
                        continue
                    if any(isinstance(item, (ast.JoinedStr, ast.TemplateStr)) for item in ast.walk(expression)):
                        strings += 1
                        continue
                    if not code.isascii() and unicodedata.normalize("NFKC", code) != code and any(
                        unicodedata.normalize("NFKC", token.string) != token.string
                        for token in tokenize.generate_tokens(iter(code.splitlines(True)).__next__)
                        if token.type == tokenize.NAME
                    ):
                        normalized += 1
                        continue
                    out.write(json.dumps({"code": code, "tree": dump(expression, code.encode().split(b"\n"))}) + "\n")
    print(f"{len(seen)} distinct expressions; left out: {strings} with f-strings, {normalized} with NFKC names")
    return 0 if seen else 1


if __name__ == "__main__":
    sys.exit(main())
