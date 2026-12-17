"""Generates src/Node from CPython's Parser/Python.asdl.

Usage: python tools/generate_nodes.py Python.asdl
Only the types in GROUPS that the parser already produces are generated. `Constant` and `Module` are written by hand.
"""
import os
import re
import sys

GROUPS = ["stmt", "expr", "comprehension", "arguments", "arg", "keyword", "alias", "type_param", "withitem", "excepthandler",
          "match_case", "pattern"]
ABSTRACT = {"stmt": "Stmt", "expr": "Expr", "type_param": "TypeParam", "pattern": "Pattern"}
PENDING = {"FormattedValue", "Interpolation", "JoinedStr", "TemplateStr"}
# Optional in the ASDL only for trees built by hand: the parser always sets them.
ALWAYS_SET = {"level", "is_lazy"}
ENUMS = {
    "expr_context": "ExprContext",
    "boolop": "BoolOperator",
    "operator": "BinaryOperator",
    "unaryop": "UnaryOperator",
    "cmpop": "ComparisonOperator",
}
JOINED_WORDS = {"withitem": "WithItem", "excepthandler": "ExceptHandler"}
RESERVED = {"List", "Yield", "Global", "Try", "While", "For", "If", "Return", "Break", "Continue", "Match"}
HEADER = "<?php\n\ndeclare(strict_types=1);\n\nnamespace RBorges\\PythonParser\\Node;\n\n"


def php_class(name):
    if name in ENUMS:
        return ENUMS[name]
    if name in JOINED_WORDS:
        return JOINED_WORDS[name]
    name = "".join(part[0].upper() + part[1:] for part in name.split("_"))
    return name + "_" if name in RESERVED else name


def php_type(asdl):
    base = asdl.rstrip("?*")
    return {"identifier": "string", "string": "string", "int": "int", "constant": "?bool"}.get(base) or php_class(base)


def kind_class(kind, group):
    # The statement `Expr` would collide with the base class of the expressions.
    return "ExprStmt" if (kind, group) == ("Expr", "stmt") else php_class(kind)


def write(name, body):
    with open(os.path.join("src", "Node", name + ".php"), "w", encoding="utf-8", newline="\n") as out:
        out.write(HEADER + body)


def node_class(name, kind, fields, parent):
    docs, params = [], []
    for asdl, field in fields:
        base = php_type(asdl)
        if asdl.endswith("*"):
            docs.append(f"     * @param list<{'?' if '?' in asdl else ''}{base}> ${field}\n")
            params.append(f"        public array ${field},\n")
        else:
            params.append(f"        public {'?' if asdl.endswith('?') and field not in ALWAYS_SET else ''}{base} ${field},\n")
    positioned = parent != "Node"
    if positioned:
        params += [f"        int ${field},\n" for field in ("lineno", "col_offset", "end_lineno", "end_col_offset")]
    body = f"final readonly class {name} extends {parent}\n{{\n"
    if docs:
        body += "    /**\n" + "".join(docs) + "     */\n"
    body += "    public function __construct(\n" + "".join(params) + "    ) {\n"
    if positioned:
        body += "        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);\n"
    body += f"    }}\n\n    public function kind(): string\n    {{\n        return '{kind}';\n    }}\n}}\n"
    write(name, body)


def main():
    source = re.sub(r"--.*", "", open(sys.argv[1], encoding="utf-8").read())
    source = source[source.index("{") + 1:source.rindex("}")]
    definitions = re.findall(r"(\w+)\s*=\s*(.*?)(?=\n\s*\w+\s*=|\Z)", source, re.S)
    for group, text in definitions:
        if group in ENUMS:
            cases = "".join(f"    case {name} = '{name}';\n" for name in re.findall(r"\w+", text))
            write(ENUMS[group], f"enum {ENUMS[group]}: string\n{{\n{cases}}}\n")
        if group not in GROUPS:
            continue
        body, _, attributes = text.partition("attributes")
        parent = ABSTRACT.get(group) or ("PositionedNode" if attributes else "Node")
        if group in ABSTRACT:
            write(parent, f"abstract readonly class {parent} extends PositionedNode\n{{\n}}\n")
        for alternative in body.split("|"):
            kind, fields = re.match(r"\s*(\w*)\s*(?:\((.*)\))?", alternative, re.S).groups()
            if kind not in PENDING and kind != "Constant":
                fields = [tuple(field.split()) for field in (fields or "").split(",") if field.strip()]
                node_class(kind_class(kind or group, group), kind or group, fields, parent)


if __name__ == "__main__":
    main()
