# Spec 0001 — Escopo, API pública e regras do pacote

- **Status**: aprovada
- **Aprovada por / data**: Rodrigo Borges, 17/12/2026

## Objetivo

Dar a ferramentas em PHP uma leitura confiável de código Python: a mesma árvore que o módulo `ast` do Python produz,
com Composer como única instalação. O primeiro consumidor é o Flow Engine, que hoje lê Python por linha e expressão
regular.

## Decisões

| Tema | Decisão | Motivo |
|---|---|---|
| Pacote | `rborges/python-parser` | Mesmo usuário do GitHub; decidido por Rodrigo em 17/12/2026. Livre no Packagist nessa data |
| Namespace | `RBorges\PythonParser` | Evita colisão com classes `PythonParser` de consumidores |
| PHP | `^8.3`, sem extensão além das padrão e sem dependência de runtime | Mesmo mínimo do Flow Engine |
| Sintaxe | Gramática do Python 3.15 | Versão estável atual; lê também código mais antigo do Python 3 |
| Técnica | Descida recursiva escrita à mão, com precedência de operadores | Sem gerador nem tabelas; erro e recuperação sob controle |
| Nós | Nomes e campos do `Python.asdl` | Documentação pronta e comparação direta com o gabarito |
| Licença | MIT | Igual ao Flow Engine |

## API pública

| Elemento | Contrato |
|---|---|
| `Parser::parse(string $code): Module` | Lança `SyntaxError` no primeiro erro |
| `Parser::parseTolerant(string $code): ParseResult` | Não lança por erro de sintaxe; devolve `module` e `errors` |
| `Lexer::tokenize(string $code): list<Token>` | Tokens, inclusive comentários; lança `SyntaxError` |
| `SyntaxError` | Mensagem, linha e coluna |
| `Node\*` | Classes `final readonly`, uma por construtor do ASDL |
| `NodeVisitor`, `NodeTraverser` | Entrada e saída de nó, com opção de não descer aos filhos |
| `NodeDumper` | JSON determinístico, usado nos testes e para depurar |

O que não está na tabela leva `@internal` e pode mudar sem aviso.

## Regras

- **Posição:** linha a partir de 1 e coluna a partir de 0, em bytes UTF-8, com início e fim, como no CPython.
- **Codificação:** UTF-8, com ou sem BOM, e Latin-1 quando declarada na linha `coding`. Latin-1 é convertida e as
  posições valem para o texto convertido. Outra codificação, ou UTF-8 inválido, é `SyntaxError`.
- **Segurança:** a lib nunca executa o código lido, não abre arquivo nem rede. Aninhamento acima do limite
  (200 por padrão) é `SyntaxError`, não estouro de memória.
- **Versão:** SemVer. Em `0.x` a API pode mudar em versão MINOR, com registro no `CHANGELOG.md`.

## Critérios de aceite

- [ ] `composer require` instala a lib sem pacote adicional de runtime.
- [x] Os elementos da tabela existem com essas assinaturas, cobertos por teste.
- [x] PHPStan no nível máximo, sem baseline.
- [x] Um teste de arquitetura falha se uma classe pública nova não estiver nesta spec nem com `@internal`.

## Fora do escopo

- Python 2.
- Resolver imports, tipos ou quem chama quem: é trabalho do consumidor.
- Gerar ou reescrever código Python.
- Comentários dentro da AST: ficam só nos tokens.
- Comentários de tipo (`# type:`): `type_comment` é omitido e `type_ignores` vem vazio, como no `ast.parse` padrão.
- Avisar que uma sintaxe não existe em certa versão do Python.

## Perguntas em aberto

Nenhuma.
