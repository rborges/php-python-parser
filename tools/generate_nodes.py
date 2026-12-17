"""Generates src/Node from CPython's Parser/Python.asdl.

Usage: python tools/generate_nodes.py Python.asdl
Only the types in GROUPS that the parser already produces are generated. `Constant` is written by hand.
"""
import os
import re
import sys

GROUPS = ["expr", "comprehension", "arguments", "arg", "keyword"]
PENDING = {"FormattedValue", "Interpolation", "JoinedStr", "TemplateStr"}
ENUMS = {
    "expr_context": "ExprContext",
    "boolop": "BoolOperator",
    "operator": "BinaryOperator",
    "unaryop": "UnaryOperator",
    "cmpop": "ComparisonOperator",
}
RESERVED = {"List", "Yield", "Global", "Try", "While", "For", "If", "Return", "Break", "Continue"}
HEADER = "<?php\n\ndeclare(strict_types=1);\n\nnamespace RBorges\\PythonParser\\Node;\n\n"


def php_class(name):
    if name in ENUMS:
        return ENUMS[name]
    name = "".join(part[0].upper() + part[1:] for part in name.split("_"))
    return name + "_" if name in RESERVED else name


def php_type(asdl):
    base = asdl.rstrip("?*")
    return {"identifier": "string", "string": "string", "int": "int"}.get(base) or php_class(base)


def write(name, body):
    with open(os.path.join("src", "Node", name + ".php"), "w", encoding="utf-8", newline="\n") as out:
        out.write(HEADER + body)


def node_class(kind, fields, parent):
    docs, params = [], []
    for asdl, name in fields:
        base = php_type(asdl)
        if asdl.endswith("*"):
            docs.append(f"     * @param list<{'?' if '?' in asdl else ''}{base}> ${name}\n")
            params.append(f"        public array ${name},\n")
        else:
            params.append(f"        public {'?' if asdl.endswith('?') else ''}{base} ${name},\n")
    positioned = parent != "Node"
    if positioned:
        params += [f"        int ${name},\n" for name in ("lineno", "col_offset", "end_lineno", "end_col_offset")]
    body = f"final readonly class {php_class(kind)} extends {parent}\n{{\n"
    if docs:
        body += "    /**\n" + "".join(docs) + "     */\n"
    body += "    public function __construct(\n" + "".join(params) + "    ) {\n"
    if positioned:
        body += "        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);\n"
    body += f"    }}\n\n    public function kind(): string\n    {{\n        return '{kind}';\n    }}\n}}\n"
    write(php_class(kind), body)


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
        parent = php_class(group) if group == "expr" else "PositionedNode" if attributes else "Node"
        if group == "expr":
            write("Expr", "abstract readonly class Expr extends PositionedNode\n{\n}\n")
        for kind, fields in re.findall(r"(\w*)\s*\((.*?)\)", body, re.S):
            if kind not in PENDING and kind != "Constant":
                node_class(kind or group, [tuple(field.split()) for field in fields.split(",")], parent)


if __name__ == "__main__":
    main()
