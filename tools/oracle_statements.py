"""Writes one JSON line per distinct simple statement found in Python files, with the tree of the module.

Usage: python oracle_statements.py OUTPUT MUTATIONS ROOT [ROOT...]
Line: {"code", "tree"}; the tree is null when Python rejects the code.
MUTATIONS is how many random changes of each statement to add, most of them invalid.
Left out, and counted: f-strings and t-strings (not parsed yet) and names that Python rewrites with NFKC.
"""
import ast
import io
import json
import random
import sys
import tokenize
import warnings

from oracle_tokens import files
from oracle_trees import dump, has_fstring, has_normalized_name, segment

SIMPLE = (
    ast.Return, ast.Delete, ast.Assign, ast.TypeAlias, ast.AugAssign, ast.AnnAssign, ast.Raise, ast.Assert,
    ast.Import, ast.ImportFrom, ast.Global, ast.Nonlocal, ast.Expr, ast.Pass, ast.Break, ast.Continue,
)
POOL = (
    "= == := += ** * , : ; . ... ( ) [ ] { } -> @ - ~ not in is if else for and or lambda await yield from import as "
    "lazy type match del return raise assert global nonlocal pass None a b 1 'c'"
).split()


def mutate(code, rng):
    tokens = [t.string for t in tokenize.generate_tokens(io.StringIO(code).readline) if t.type != tokenize.COMMENT]
    for _ in range(rng.randint(1, 2)):
        index = rng.randrange(len(tokens))
        action = rng.randrange(4)
        if action == 0 and len(tokens) > 1:
            del tokens[index]
        elif action == 1:
            tokens.insert(index, rng.choice(POOL))
        elif action == 2:
            tokens[index] = rng.choice(POOL)
        else:
            other = rng.randrange(len(tokens))
            tokens[index], tokens[other] = tokens[other], tokens[index]
    return " ".join(tokens).strip() + "\n"


def main():
    warnings.simplefilter("ignore")
    sys.setrecursionlimit(10000)
    rng = random.Random(1)
    seen, counts = set(), {"valid": 0, "invalid": 0, "f-strings": 0, "NFKC names": 0, "compound": 0}
    with open(sys.argv[1], "w", encoding="utf-8", newline="\n") as out:

        def add(code):
            if code in seen:
                return
            seen.add(code)
            try:
                tree = ast.parse(code)
            except (SyntaxError, ValueError):
                # Without the tree there is no way to tell an f-string from another string.
                if any(t.type in (tokenize.FSTRING_START, tokenize.TSTRING_START) for t in leading_tokens(code)):
                    counts["f-strings"] += 1
                    return
                counts["invalid"] += 1
                out.write(json.dumps({"code": code, "tree": None}) + "\n")
                return
            if has_fstring(tree):
                counts["f-strings"] += 1
            elif has_normalized_name(code):
                counts["NFKC names"] += 1
            elif not all(isinstance(statement, SIMPLE) for statement in tree.body):
                counts["compound"] += 1
            else:
                counts["valid"] += 1
                out.write(json.dumps({"code": code, "tree": dump(tree, code.encode().split(b"\n"))}) + "\n")

        for root in sys.argv[3:]:
            for path in files(root):
                try:
                    with tokenize.open(path) as handle:
                        source = handle.read()
                    tree = ast.parse(source)
                except (SyntaxError, ValueError):
                    continue
                lines = source.encode("utf-8", "surrogatepass").split(b"\n")
                for node in ast.walk(tree):
                    if isinstance(node, SIMPLE):
                        code = segment(node, lines) + "\n"
                        if code not in seen:
                            add(code)
                            for _ in range(int(sys.argv[2])):
                                add(mutate(code, rng))
    print(", ".join(f"{count} {name}" for name, count in counts.items()))
    return 0 if counts["valid"] else 1


def leading_tokens(code):
    """The tokens before the first error."""
    try:
        yield from tokenize.generate_tokens(io.StringIO(code).readline)
    except (SyntaxError, tokenize.TokenError):
        return


if __name__ == "__main__":
    sys.exit(main())
