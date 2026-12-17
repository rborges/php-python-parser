"""Shared by the oracles: turns a tree of the `ast` module into the structure written by NodeDumper."""
import ast
import base64
import math
import tokenize
import unicodedata


def text(value):
    raw = value.encode("utf-8", "surrogatepass")
    try:
        return raw.decode("utf-8")
    except UnicodeDecodeError:
        return {"base64": base64.b64encode(raw).decode()}


def number(value):
    return "inf" if math.isinf(value) else value


def constant(node, lines):
    value = node.value
    kind = type(value).__name__
    if value is None or value is Ellipsis:
        return ("None" if value is None else "Ellipsis"), None
    if isinstance(value, bool):
        return kind, value
    if isinstance(value, int):
        if value <= 0x7FFFFFFFFFFFFFFF:
            return kind, value
        return kind, lines[node.lineno - 1][node.col_offset:node.end_col_offset].decode()
    if isinstance(value, float):
        return kind, number(value)
    if isinstance(value, complex):
        return kind, number(value.imag)
    if isinstance(value, bytes):
        return kind, {"base64": base64.b64encode(value).decode()}
    return kind, text(value)


def dump(node, lines):
    if isinstance(node, list):
        return [dump(item, lines) for item in node]
    if isinstance(node, (ast.expr_context, ast.boolop, ast.operator, ast.unaryop, ast.cmpop)):
        return type(node).__name__
    if not isinstance(node, ast.AST):
        return node
    result = {"_type": type(node).__name__}
    if isinstance(node, ast.Constant):
        result["type"], result["value"] = constant(node, lines)
        result["kind"] = node.kind
    else:
        for name in node._fields:
            result[name] = dump(getattr(node, name, None), lines)
    for name in node._attributes:
        result[name] = getattr(node, name)
    return result


def segment(node, lines):
    selected = lines[node.lineno - 1:node.end_lineno]
    selected[-1] = selected[-1][:node.end_col_offset]
    selected[0] = selected[0][node.col_offset:]
    return b"\n".join(selected).decode()


def has_fstring(tree):
    return any(isinstance(item, (ast.JoinedStr, ast.TemplateStr)) for item in ast.walk(tree))


def has_match(tree):
    return any(isinstance(item, ast.Match) for item in ast.walk(tree))


def has_normalized_name(code):
    """Whether Python rewrites a name with NFKC, which the library does not do."""
    if code.isascii() or unicodedata.normalize("NFKC", code) == code:
        return False
    return any(
        unicodedata.normalize("NFKC", token.string) != token.string
        for token in tokenize.generate_tokens(iter(code.splitlines(True)).__next__)
        if token.type == tokenize.NAME
    )
