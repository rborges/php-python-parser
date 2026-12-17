# Spec 0003 — Parser e AST

- **Status**: implementada em 17/12/2026
- **Aprovada por / data**: Rodrigo Borges, 17/12/2026

## Objetivo

Produzir, a partir dos tokens, a mesma árvore que `ast.parse` do Python 3.15.

## Entregas, na ordem

Cada etapa é um PR com testes próprios.

1. **Expressões** (feita em 17/12/2026)**:** nomes, literais, operadores, comparação encadeada, chamadas, atributos, índices, coleções,
   compreensões, `lambda`, ternário, `:=`, `await`, `yield`.
2. **Instruções simples** (feita em 17/12/2026)**:** atribuições, anotações, `import` (inclusive `lazy`), `return`, `raise`, `assert`, `del`,
   `global`, `nonlocal`, `type`.
3. **Blocos** (feita em 17/12/2026)**:** `def`, `class`, decorators, parâmetros (`/`, `*`, `**`), parâmetros de tipo, `if`, `for`, `while`,
   `with`, `try`, `except*` e as formas `async`.
4. **`match`** e todos os padrões (feita em 17/12/2026).
5. **f-strings e t-strings** como nós, com concatenação implícita (feita em 17/12/2026).
6. **Modo tolerante** (feita em 17/12/2026).

## Regras

- **Nós:** todos os tipos alcançáveis por `Module` no `Python.asdl`. `Interactive`, `Expression` e `FunctionType` ficam
  de fora, por pertencerem a outros modos do `ast.parse`.
- **Contexto:** `Name`, `Attribute`, `Subscript`, `Starred`, `List` e `Tuple` informam `Load`, `Store` ou `Del`.
- **Constantes:** guardam o valor e o texto original. Inteiro que não cabe em `int` do PHP fica só com o texto.
- **Palavras contextuais:** `match`, `case`, `type` e `lazy` continuam válidas como nome (`match = 1`, `type(x)`).
- **Duas diferenças assumidas**, porque resolvê-las exigiria a tabela Unicode completa no pacote:
  `\N{NOME}` fica como está escrito no valor da string, sem conferir se o nome existe, e nomes não são normalizados (o Python trata `ª` como `a`).
- **Nome diferente do ASDL:** a instrução `Expr` é a classe `ExprStmt`, porque `Expr` é a base das expressões.
  `kind()` e o `NodeDumper` continuam devolvendo `Expr`.
- **`from __future__ import barry_as_FLUFL`** (brincadeira do CPython que troca `!=` por `<>`) não muda a sintaxe.
- **Alvo inválido** (`f() = 1`, `del 1`) é `SyntaxError`.
- **Erros que o `ast.parse` também não aponta**, como `return` fora de função, não são verificados.

## Modo tolerante

- Com erro numa instrução, registra o erro, pula até a próxima linha lógica do mesmo bloco e continua. Numa linha
  com `;`, a linha inteira sai.
- Erro no cabeçalho de um bloco descarta o bloco inteiro, com os `elif`, `else`, `except`, `finally` e `case` dele.
- Bloco em que todas as instruções têm erro continua na árvore, com o corpo vazio.
- Erro do tokenizer (string ou parêntese sem fim) encerra a leitura e mantém o que veio antes.
- Nunca inventa nó para completar código quebrado.
- Em código válido, a árvore é idêntica à de `parse`.

## Critérios de aceite

- [x] Árvore e posições idênticas às do gabarito em 100% dos arquivos do corpus que o Python 3.15 aceita, salvo as
      diferenças assumidas em "Regras" e as codificações fora da spec 0001.
- [x] Todo tipo de nó da regra "Nós" aparece em ao menos uma fixture versionada.
- [x] Todo exemplo da lista de código inválido é recusado por `parse`, com a linha correta.
- [x] Um arquivo com uma função quebrada entre duas válidas devolve as duas válidas e um erro.
- [x] Expressão com 10 mil parênteses aninhados devolve `SyntaxError`, sem derrubar o processo.
- [x] Velocidade e memória medidas e registradas. Meta: 30 mil linhas por segundo, com o tokenizer.

## Medições da etapa 1 (17/12/2026, PHP 8.3 sem JIT, em Docker)

| Expressões comparadas | Quantidade | Diferentes | Linhas por segundo |
|---|---|---|---|
| Biblioteca padrão do Python 3.15.3 | 94.373 | 0 | 110 mil |
| Biblioteca padrão do Python 3.14, com os testes | 288.503 | 0 | 89 mil |
| Corpus local | 38.843 | 0 | 66 mil |
| Alteradas ao acaso, válidas e inválidas | 60.031 | 0 | – |

Expressões com f-strings ou t-strings ficaram de fora até a etapa 5. Nas alteradas ao acaso, a lib também precisa
recusar tudo o que o Python recusa.

## Medições da etapa 2 (17/12/2026, mesmas condições)

| Instruções simples comparadas | Quantidade | Diferentes | Linhas por segundo |
|---|---|---|---|
| Biblioteca padrão do Python 3.15.3 | 74.637 | 0 | 67 mil |
| Biblioteca padrão do Python 3.14, com os testes | 252.779 | 0 | 51 mil |
| Corpus local | 31.125 | 0 | 36 mil |
| Alteradas ao acaso (98.612 válidas e 181.336 inválidas) | 279.948 | 0 | – |

Cada instrução foi lida sozinha, como um arquivo. Arquivos inteiros entram na comparação a partir da etapa 3.

## Medições da etapa 3 (17/12/2026, mesmas condições)

| Comparados | Quantidade | Diferentes | Linhas por segundo |
|---|---|---|---|
| Arquivos inteiros da biblioteca padrão do Python 3.15.3 e fixtures | 418 | 0 | 101 mil |
| Blocos alterados ao acaso (4.795 válidos e 29.537 inválidos) | 34.332 | 0 | – |

Ficaram de fora 285 arquivos com f-strings, 2 com `match` e 1 com nome normalizado (NFKC).

## Medições da etapa 4 (17/12/2026, mesmas condições)

| Comparados | Quantidade | Diferentes |
|---|---|---|
| Arquivos inteiros da biblioteca padrão e fixtures, agora com `match` | 420 | 0 |
| `match` alterados ao acaso (2.457 válidos e 24.460 inválidos) | 26.917 | 0 |
| Blocos das fixtures alterados ao acaso (2.910 válidos e 21.187 inválidos) | 24.097 | 0 |

## Medições da etapa 5 (17/12/2026, mesmas condições)

| Arquivos inteiros comparados | Quantidade | Diferentes | Linhas por segundo |
|---|---|---|---|
| Biblioteca padrão do Python 3.15.3 e fixtures | 705 | 0 | 106 mil |
| Biblioteca padrão do Python 3.14, com os testes | 1.842 | 0 | 80 mil |
| Corpus local | 1.596 | 0 | 67 mil |

| Trechos alterados ao acaso | Quantidade | Diferentes |
|---|---|---|
| Blocos da biblioteca padrão (12.949 válidos e 79.753 inválidos) | 92.702 | 0 |
| Instruções da biblioteca padrão (93.184 válidas e 123.973 inválidas) | 217.157 | 0 |
| f-strings e t-strings das fixtures (6.099 válidas e 36.080 inválidas) | 42.179 | 2, por `\N{NOME}` inexistente |

Ficaram de fora 3 arquivos com nome normalizado (NFKC) e 5 em codificação que a lib não lê.

## Medições da etapa 6 (17/12/2026, mesmas condições)

| Verificação | Quantidade | Falhas |
|---|---|---|
| Arquivos válidos: mesma árvore de `parse`, sem erros | 705 | 0 |
| Código alterado ao acaso: aponta erro só quando o Python recusa, sem travar | 143.716 | 0 |
| Arquivo com uma instrução quebrada: um erro e o resto da árvore igual | 3.134 | 0 |

Memória no maior código da biblioteca padrão (`_pydecimal.py`, 6.515 linhas): pico de 11 MB, com 6 MB na árvore.

## Fora do escopo

Mensagens de erro idênticas às do CPython, tabela de símbolos e análise de escopo.
