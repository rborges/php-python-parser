"""Writes one JSON line per Python file with its tree, and optionally random changes of its statements.

Usage: python oracle_modules.py OUTPUT MUTATIONS ROOT [ROOT...]
Line: {"path" or "code", "tree"}; the tree is null when Python rejects the code.
MUTATIONS is how many random changes of each top-level statement to add instead of the files.
Left out, and counted: files in encodings the library does not read and names that Python rewrites with NFKC.
"""
import ast
import io
import json
import os
import random
import sys
import tokenize
import warnings

from oracle_statements import POOL, leading_tokens
from oracle_tokens import files
from oracle_trees import dump, has_fstring, has_match, has_normalized_name, segment

WORDS = POOL + "def class if elif else: while with try: except except* finally: case async f(x) x: \n \n\x20\x20\x20\x20".split(" ")
ENCODINGS = {"utf-8", "utf-8-sig", "iso-8859-1"}


def mutate(code, rng):
    """Changes one or two tokens in place, so that lines and indentation stay as they are."""
    lines = code.splitlines(True)
    for _ in range(rng.randint(1, 2)):
        starts = [0]
        for line in lines:
            starts.append(starts[-1] + len(line))
        spans = [
            (starts[t.start[0] - 1] + t.start[1], starts[t.end[0] - 1] + t.end[1])
            for t in leading_tokens(code)
            if t.end[0] <= len(lines) and t.start != t.end and t.type != tokenize.COMMENT
        ]
        if not spans:
            break
        start, end = rng.choice(spans)
        action = rng.randrange(4)
        if action == 0:
            code = code[:start] + code[end:]
        elif action == 1:
            code = code[:start] + rng.choice(WORDS) + " " + code[start:]
        elif action == 2:
            code = code[:start] + rng.choice(WORDS) + code[end:]
        else:
            other = rng.choice(spans)
            code = code[:start] + code[other[0]:other[1]] + code[end:]
        lines = code.splitlines(True)
    return code


def has_fstring_token(code):
    return any(t.type in (tokenize.FSTRING_START, tokenize.TSTRING_START) for t in leading_tokens(code))


def main():
    warnings.simplefilter("ignore")
    sys.setrecursionlimit(20000)
    mutations, rng = int(sys.argv[2]), random.Random(2)
    seen = set()
    counts = {"valid": 0, "invalid": 0, "with f-strings": 0, "with match": 0, "with NFKC names": 0, "unsupported": 0}

    with open(sys.argv[1], "w", encoding="utf-8", newline="\n") as out:

        def add(raw, text, origin):
            try:
                tree = ast.parse(raw)
            except (SyntaxError, ValueError):
                if has_fstring_token(text):
                    counts["with f-strings"] += 1
                    return
                counts["invalid"] += 1
                out.write(json.dumps(origin | {"tree": None}) + "\n")
                return
            reason = "with f-strings" if has_fstring(tree) else "with match" if has_match(tree) else None
            reason = reason or ("with NFKC names" if has_normalized_name(text) else None)
            counts[reason or "valid"] += 1
            if reason is None:
                out.write(json.dumps(origin | {"tree": dump(tree, text.encode("utf-8", "surrogatepass").split(b"\n"))}) + "\n")

        for root in sys.argv[3:]:
            for path in files(root):
                with open(path, "rb") as handle:
                    raw = handle.read()
                try:
                    encoding, _ = tokenize.detect_encoding(io.BytesIO(raw).readline)
                    text = raw.decode(encoding).replace("\r\n", "\n").replace("\r", "\n")
                except (SyntaxError, ValueError):
                    encoding, text = "", ""
                if encoding not in ENCODINGS:
                    counts["unsupported"] += 1
                elif not mutations:
                    add(raw, text, {"path": path.replace(os.sep, "/")})
                else:
                    try:
                        body = ast.parse(raw).body
                    except (SyntaxError, ValueError):
                        continue
                    lines = text.encode("utf-8", "surrogatepass").split(b"\n")
                    for node in body:
                        if isinstance(node, (ast.Expr, ast.Assign, ast.Import, ast.ImportFrom)):
                            continue
                        code = segment(node, lines) + "\n"
                        for _ in range(mutations if len(code) < 4000 else 0):
                            changed = mutate(code, rng)
                            if changed not in seen:
                                seen.add(changed)
                                add(changed, changed, {"code": changed})
    print(", ".join(f"{count} {name}" for name, count in counts.items()))
    return 0 if counts["valid"] else 1


if __name__ == "__main__":
    sys.exit(main())
