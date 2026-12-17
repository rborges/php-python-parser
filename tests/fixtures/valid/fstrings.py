name, width, d = "é", 5, {"k": 1}
a = f"hello {name}!" F'{name!r:>{width}}' rf"\d{name}" f""
b = f"{{literal}} {name=} {d["k"]} {(lambda x: x)(1)} {(y := 2)} {name != 'a'}"
c = f"""{
    name  # comment
    :>10
} {f'{f"{1}"}'} \N{BULLET} \{name}"""
e = f"{width:{'>'}{10}}" f'{width:%Y-%m}' f"{ {1: 2}[1] }" f"{width:=5}"
t = t"hi {name!s:^{width}}" tr'\{name}'
