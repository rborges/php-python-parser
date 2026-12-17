# Spec 0005 — Publicação

- **Status**: rascunho
- **Aprovada por / data**:

## Objetivo

Permitir `composer require rborges/python-parser`, com versões rastreáveis.

## O que vai no repositório

- `README.md` em inglês: instalação, exemplo curto, versões suportadas, limites e diferenças em relação ao `ast`.
- `CHANGELOG.md` (Keep a Changelog), `LICENSE` (MIT), `SECURITY.md` e `composer.json` validado.
- `.gitattributes` com `export-ignore` para testes, specs e CI.

## Passos

| # | Passo | Quem |
|---|---|---|
| 1 | Criar o repositório público no GitHub | Rodrigo |
| 2 | Revisar o histórico inteiro em busca de segredo ou dado de terceiro, antes do primeiro push | Claude prepara, Rodrigo confirma |
| 3 | Primeiro push e proteção da `main` (integração só por PR, com CI verde) | Rodrigo autoriza |
| 4 | Cadastrar o pacote no Packagist e ligar a atualização automática | Rodrigo |
| 5 | Criar a tag `v0.1.0`; o CI confere a versão no changelog e cria a release | Rodrigo autoriza |
| 6 | Instalar num projeto vazio e rodar o exemplo do README | Claude |

## Versões

- `0.1.0`: specs 0002 a 0004 implementadas e todos os critérios atendidos.
- `1.0.0`: depois da spec 0006, com a API confirmada por um consumidor real.

Versão publicada não é alterada nem tem a tag movida. Defeito se corrige com versão nova.

## Critérios de aceite

- [ ] O pacote instalado num projeto vazio executa o exemplo do README.
- [ ] O pacote baixado não contém testes, specs nem arquivos de CI.
- [ ] Uma tag sem seção correspondente no changelog faz o CI falhar.
- [ ] Nenhum nome de empresa, cliente ou sistema privado aparece nos arquivos ou no histórico.
