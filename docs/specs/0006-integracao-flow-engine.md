# Spec 0006 — Troca do leitor de Python no Flow Engine

- **Status**: rascunho
- **Aprovada por / data**:
- **Repositório afetado**: `flow-engine` (issue #39)

## Objetivo

Trocar a leitura por linha pela AST, sem perder nada do que o Flow Engine já encontra.

## Comportamento atual

`PythonParser.php` (cerca de 2.700 linhas) mistura leitura de texto com resolução de chamadas.
`PythonBranchCounter.php` lê o texto outra vez para contar os ramos.

## Desenho

- A lib assume a leitura. Resolução de imports, tipos, rotas e entrypoints continua no Flow Engine.
- O contrato `FileParser::parse` e o formato dos ids não mudam.
- Usa `parseTolerant`; os erros viram `parseDiagnostics`.
- A contagem de ramos passa a usar a mesma árvore, sem ler o arquivo de novo.
- Na transição, `FLOW_ENGINE_PYTHON_READER=line|ast` escolhe o leitor. O padrão começa em `line`.
- O leitor usado entra na chave do cache.

## Etapas

1. Adicionar a lib e o leitor novo, desligado por padrão.
2. Comparar os dois leitores em repositórios reais: nós, arestas, rotas e chamadas não resolvidas.
3. Classificar cada diferença como ganho, perda ou correção. Perda impede a etapa 4.
4. Tornar `ast` o padrão.
5. Remover o leitor antigo na versão seguinte.

## Critérios de aceite

- [ ] Os testes atuais de Python passam com os dois leitores. Expectativa só muda com justificativa no PR.
- [ ] O benchmark de recall de Python continua em 1,00, sem aresta proibida.
- [ ] Nenhuma perda sem explicação na comparação da etapa 2.
- [ ] A análise sem cache de um projeto Python não passa de 1,25 vez o tempo atual.
- [ ] Os resultados da comparação ficam fora do repositório; nele entram só totais, sem nomes.

## Como reverter

Voltar `FLOW_ENGINE_PYTHON_READER` para `line`. Depois da etapa 5, voltar à versão anterior do Flow Engine.

## Fora do escopo

- Os falsos `safeToRemove` de código no nível do módulo: correção separada, já no roadmap do Flow Engine, que não
  precisa esperar esta lib.
- TypeScript, Go e Dart.
