# Spec 0004 — Testes comparados com o `ast` do Python

- **Status**: aprovada
- **Aprovada por / data**: Rodrigo Borges, 17/12/2026

## Objetivo

Provar que a lib lê Python como o Python lê, sem depender de expectativas escritas à mão. O Python entra só no
desenvolvimento e no CI, nunca na instalação de quem usa a lib.

## Como funciona

1. Um script Python gera o gabarito em JSON, com `ast` e `tokenize`, na imagem Docker oficial `python:3.15` em versão
   exata.
2. `NodeDumper` gera o mesmo formato a partir da lib.
3. O comparador aponta o primeiro nó diferente: arquivo, linha, campo, esperado e obtido.

## Camadas

| Camada | Conteúdo | Quando roda |
|---|---|---|
| Unitária | Casos de borda das specs 0002 e 0003 | Todo PR |
| Fixtures | Arquivos pequenos, escritos para o projeto, com gabarito versionado | Todo PR, sem precisar de Python |
| Código inválido | Exemplos que `parse` deve recusar | Todo PR |
| Biblioteca padrão | Os `.py` da imagem do Python 3.15, inclusive os testes dela, se presentes | Todo PR que mexe em `src/`; semanal na `main` |
| Corpus local | Pastas indicadas em `PYTHON_PARSER_CORPUS` | Manual, na máquina de quem desenvolve |

## Regras

- Arquivo que o próprio Python recusa sai da comparação de árvore e entra na contagem do relatório.
- O relatório sempre mostra quantos arquivos foram comparados. Zero arquivos é falha.
- **Corpus local é privado:** caminho, nome ou trecho dele não entra no repositório, em issue nem no CI. Um defeito
  achado ali vira fixture reescrita com nomes fictícios.
- Arquivos da biblioteca padrão não são copiados para o repositório.
- Gabarito não é editado à mão; é regenerado pelo script, e a diferença é revisada no PR.

## Critérios de aceite

- [x] Um comando local e o CI executam a mesma comparação (`tools/compare_stdlib.sh`).
- [x] Alterar de propósito um campo ou uma posição faz a comparação falhar.
- [x] O CI roda em PHP 8.3, 8.4 e 8.5 no Linux, e em PHP 8.3 no Windows.
- [x] Cobertura de linhas de `src/` de pelo menos 90%.
- [ ] Cada defeito corrigido deixa uma fixture que falhava antes.
