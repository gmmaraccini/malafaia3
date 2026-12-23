# API de consultas SPC Brasil

API em PHP com um processo Node.js/Playwright que entra no portal do SPC com o operador configurado e executa a consulta.

## Rotas

`POST /{consulta}`, com `Content-Type: application/json` e o header `X-API-Key`:

```json
{"documento":"04875298633"}
```

Consultas disponíveis: `spc-maxi` (SPC MAXI 325, sem insumos opcionais). O tipo é detectado pelo documento: 11 dígitos é CPF e 14 caracteres é CNPJ (numérico ou alfanumérico), com ou sem pontuação.

## Respostas

Sucesso (HTTP 200): `status: "ok"`, `consulta`, `tipo` (`cpf` ou `cnpj`), `documento` e `resultado`.

`resultado` é estruturado a partir da tela do portal (`resultado.php`):

| chave | conteúdo |
|---|---|
| `produto`, `operador`, `data_hora`, `protocolo` | dados da consulta |
| `restricao` | `true` se houver SPC, Serasa, protesto, CCF ou outra ocorrência |
| `consumidor` | cadastro. `tipo` é `pessoa_fisica` ou `pessoa_juridica`, e os campos mudam conforme o tipo |
| `resumo` | quantidade, última ocorrência (`AAAA-MM`) e valor total de cada ocorrência |
| `contatos_adicionais` | endereços, e-mails e telefones |
| `spc` | lista de registros de inadimplência |
| `pendencias_financeiras_serasa` | totais e `itens` |
| `ccf` | cheques sem fundo |
| `protestos` | totais e `itens` |
| `consultas_realizadas` | contagem por período e `itens` |
| `ultimo_telefone_informado`, `ultimo_endereco_informado`, `contumacia`, `dados_agencia_bancaria` | previstos no XML do WebService e ainda não mapeados: vêm `null` |
| `avisos` | só aparece se a quantidade lida divergir do resumo do portal |

No `consumidor`, os campos do XML que a tela do SPC MAXI não mostra vêm `null`, depois dos campos lidos. PF: `nome_mae`, `nome_pai`, `sexo`, `estado_civil`, `signo`, `numero_rg`, `uf_rg`, `numero_titulo_eleitor`, `pessoa_estrangeira`, `regiao_origem_cpf`, `telefone_residencial`, `telefone_comercial`. PJ: `nome_comercial`, `natureza_juridica`, `atividade_economica_principal`, `atividades_economicas_secundarias`.

Datas em `AAAA-MM-DD`, data e hora com fuso `-03:00` e valores como número. Se a tela do portal mudar e não puder ser interpretada, a resposta é 502 com `codigo: "resultado_nao_estruturado"`.

Erro: `status: "erro"`, `codigo`, `etapa` e `mensagem`.

| codigo | HTTP |
|---|---|
| operador_horario_nao_permitido | 503 |
| operador_bloqueado | 503 |
| credenciais_invalidas | 502 |
| resultado_nao_estruturado | 502 |
| configuracao_ausente | 500 |
| demais falhas do portal | 502 |
| entrada inválida | 400 |
| chave ausente ou incorreta | 401 |
| rota inexistente | 404 |

## Execução local

```sh
npm ci
cp .env.example .env
php -S 127.0.0.1:8080 index.php
```

Preencha `SPC_OPERADOR`, `SPC_SENHA` e `SPC_PALAVRA_SECRETA` no `.env`. O arquivo não é versionado. A chave de acesso (`API_KEY`, 32 caracteres ou mais, gerada com `openssl rand -hex 32`) é obrigatória com `REQUIRE_API_KEY=1`. Sem o header `X-API-Key` correto, a resposta é 401.

## Nova consulta

Adicione uma entrada em `CONSULTAS` no `index.php` com o `idProdutoWeb` e o `__idFuncionalidade` de PF e PJ. A rota passa a ser `POST /{nova-consulta}`.

## Limitações

O operador tem janela de horário no SPC. Fora dela o portal recusa o login. Cada requisição faz um login novo. Cada consulta bem-sucedida é cobrada pelo SPC na entidade do operador.
