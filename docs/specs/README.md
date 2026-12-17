# Specs do php-python-parser

Lib PHP que lê código Python e devolve a AST, sem precisar de Python instalado.

| Spec | Entrega | Depende de | Versão |
|---|---|---|---|
| [0001](0001-escopo-e-api.md) | Escopo, API pública e regras do pacote | – | – |
| [0002](0002-tokenizer.md) | Tokenizer | 0001 | – |
| [0003](0003-parser-e-ast.md) | Parser e AST | 0002 | – |
| [0004](0004-testes-com-gabarito.md) | Testes comparados com o `ast` do Python | 0001; cresce com 0002 e 0003 | – |
| [0005](0005-publicacao.md) | Publicação no GitHub e no Packagist | 0002 a 0004 | `0.1.0` |
| [0006](0006-integracao-flow-engine.md) | Troca do leitor de Python no Flow Engine | 0005 | `1.0.0` |

Status possíveis: rascunho, aprovada, implementada. Nenhuma spec é implementada antes de aprovada.

Referências, na branch `3.15` de `python/cpython`: `Parser/Python.asdl` (nós), `Grammar/python.gram` (gramática),
`Grammar/Tokens` (tokens) e a Language Reference, capítulo "Lexical analysis".
