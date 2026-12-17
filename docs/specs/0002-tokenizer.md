# Spec 0002 — Tokenizer

- **Status**: aprovada
- **Aprovada por / data**: Rodrigo Borges, 17/12/2026

## Objetivo

Transformar o texto em tokens com posição exata, resolvendo num só lugar o que mais quebra a leitura por linha:
indentação, strings e expressões em várias linhas.

## Comportamento

- Tipos de token conforme `Grammar/Tokens`, mais `COMMENT` e `NL` (quebra de linha sem valor sintático).
- **Indentação:** pilha de níveis que emite `INDENT` e `DEDENT`. Tab avança até o próximo múltiplo de 8. Mistura
  ambígua de tab e espaço, ou recuo para um nível inexistente, é erro.
- **Continuação:** dentro de `()`, `[]` e `{}`, ou depois de `\`, a quebra não encerra a instrução.
- **Strings:** prefixos `r`, `b`, `u`, `f`, `t` e combinações válidas, sem distinção de maiúsculas; aspas simples e
  triplas.
- **f-strings e t-strings:** tokens `START`, `MIDDLE` e `END`, com o conteúdo de `{}` lido como código. Aceita
  aninhamento, reuso das mesmas aspas, `!r`, `:formato`, `{x=}` e `{{`.
- **Números:** decimal, `0x`, `0o`, `0b`, ponto flutuante, expoente, imaginário e `_` entre dígitos.
- **Nomes:** Unicode, conforme a Language Reference. `match`, `case`, `type`, `lazy` e `_` saem como `NAME`; quem
  decide o papel é o parser.
- Aceita `\n`, `\r\n` e `\r`.

## Casos de borda

| Entrada | Resultado |
|---|---|
| Arquivo vazio ou só com comentários | Tokens válidos, sem erro |
| Última linha sem quebra | `NEWLINE` e os `DEDENT` pendentes são emitidos |
| String ou parêntese sem fechamento | `SyntaxError` na posição de abertura |
| `def` ou `#` dentro de string | Parte da string |
| Comentário na coluna 0 dentro de um bloco | Não encerra o bloco |
| Byte nulo | `SyntaxError` |

## Critérios de aceite

- [x] Tokens iguais aos do módulo `tokenize` do Python 3.15 (tipo, texto, início e fim) em todo o corpus da spec 0004,
      descontadas diferenças de formato listadas e justificadas no teste.
- [x] Cada linha da tabela de casos de borda tem um teste.
- [x] O tempo cresce de forma linear: dobrar o arquivo não passa de 2,5 vezes o tempo.
- [x] Velocidade medida e registrada. Meta inicial, a confirmar: 100 mil linhas por segundo em PHP 8.3 sem JIT.

## Medições (17/12/2026, PHP 8.3 sem JIT, em Docker)

| Corpus | Arquivos comparados | Diferentes | Linhas por segundo |
|---|---|---|---|
| Biblioteca padrão do Python 3.15.3 | 692 | 0 | 320 mil |
| Biblioteca padrão do Python 3.14, com os testes | 1.845 | 1 (codificação KOI8-R, fora do escopo) | 255 mil |
| Corpus local | 1.596 | 0 | 205 mil |

Nenhuma diferença de formato em relação ao `tokenize` precisou ser aceita.

## Fora do escopo

Tokenizar a partir de stream e reaproveitar tokens entre edições do arquivo.
