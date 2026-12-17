"""Writes one JSON line per Python file with the tokens of the `tokenize` module.

Usage: python oracle_tokens.py OUTPUT ROOT [ROOT...]
Line: {"path", "valid": whether ast.parse accepts it, "tokens": [[type, text, line, col, end line, end col]...]}
Columns are UTF-8 byte offsets and line breaks are normalized to \\n.
"""
import ast
import io
import json
import os
import sys
import token
import tokenize
import warnings

SKIP = {"node_modules", "site-packages", "__pycache__", ".git", "venv", ".venv"}


def files(root):
    if os.path.isfile(root):
        yield root
        return
    for base, dirs, names in os.walk(root):
        dirs[:] = sorted(d for d in dirs if d not in SKIP and not os.path.exists(os.path.join(base, d, "pyvenv.cfg")))
        for name in sorted(names):
            if name.endswith(".py"):
                yield os.path.join(base, name)


def tokens_of(raw):
    encoding, _ = tokenize.detect_encoding(io.BytesIO(raw).readline)
    text = raw.decode(encoding).replace("\r\n", "\n").replace("\r", "\n")
    lines = text.split("\n")

    def column(line, col):
        source = lines[line - 1] if line <= len(lines) else ""
        return len(source[:col].encode()) + max(0, col - len(source))

    return [
        [token.tok_name[t.exact_type], t.string, t.start[0], column(*t.start), t.end[0], column(*t.end)]
        for t in tokenize.generate_tokens(io.StringIO(text).readline)
    ]


def main():
    warnings.simplefilter("ignore")
    total = valid = 0
    with open(sys.argv[1], "w", encoding="utf-8", newline="\n") as out:
        for root in sys.argv[2:]:
            for path in files(root):
                with open(path, "rb") as handle:
                    raw = handle.read()
                entry = {"path": path.replace(os.sep, "/"), "valid": True, "tokens": []}
                try:
                    ast.parse(raw)
                    entry["tokens"] = tokens_of(raw)
                except (SyntaxError, ValueError, RecursionError, MemoryError) as error:
                    entry["valid"] = False
                    entry["error"] = f"{type(error).__name__}: {error}"
                total += 1
                valid += entry["valid"]
                out.write(json.dumps(entry, ensure_ascii=False) + "\n")
    print(f"{total} files, {valid} valid")
    return 0 if total else 1


if __name__ == "__main__":
    sys.exit(main())
