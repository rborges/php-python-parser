"""Writes tests/fixtures/*.jsonl, the expected results of the versioned fixtures. Run from the project root."""
import ast
import json
import os
import sys
import warnings

from oracle_trees import dump


def snippets(name):
    with open(name, encoding="utf-8") as source:
        return source.read().removesuffix("\n").split("\n---\n")


def statements():
    with open("statements.jsonl", "w", newline="\n") as out:
        for code in snippets("statements.txt"):
            out.write(json.dumps({"code": code, "tree": dump(ast.parse(code), code.encode().split(b"\n"))}) + "\n")
    with open("invalid_statements.jsonl", "w", newline="\n") as out:
        for code in snippets("invalid_statements.txt"):
            try:
                ast.parse(code)
            except SyntaxError as error:
                out.write(json.dumps({"code": code, "line": error.lineno}) + "\n")
                continue
            print("Python accepts:", code)
            return 1
    return 0


def main():
    warnings.simplefilter("ignore")
    os.chdir("tests/fixtures")
    with open("expressions.txt", encoding="utf-8") as source, open("expressions.jsonl", "w", newline="\n") as out:
        for code in source.read().splitlines():
            tree = dump(ast.parse(code, mode="eval").body, [code.encode()])
            out.write(json.dumps({"code": code, "tree": tree}) + "\n")
    with open("invalid_expressions.txt", encoding="utf-8") as source:
        for code in source.read().splitlines():
            try:
                ast.parse(code, mode="eval")
            except SyntaxError:
                continue
            print("Python accepts:", code)
            return 1
    return statements()


if __name__ == "__main__":
    sys.exit(main())
