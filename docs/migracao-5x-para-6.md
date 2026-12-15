# Migração do Map-OS 5.x para a v6

Este guia leva uma instalação da série 5 para a v6. Quem ainda está na 4.x segue antes o [guia 4.x → v5](migracao-4x-para-5.md) e depois este.

A v6 traz a API v2 e os status da OS configuráveis (tela nova em Configurações > Status da OS). A mudança que quebra compatibilidade é na API: **a API v1 (`/api/v1`) foi removida** e substituída pela v2 (`/api/v2`). Quem não usa a API, nem o aplicativo do Map-OS, e não lê o banco direto (relatório próprio, BI, integração por SQL), só precisa rodar a atualização do banco: o painel continua igual até alguém configurar os status. Quem lê o banco direto tem uma troca a fazer, `os.status` virou `os.status_id` (veja "Status da OS").

> Faça a atualização primeiro numa **cópia** do servidor e do banco, confira o resultado e só então repita em produção.

## 1. Antes de atualizar

- **Aplicativo e integrações:** confirme que o app (ou a sua integração) já usa a API v2. Depois da atualização, as chamadas para `/api/v1` respondem `404`. O aplicativo oficial do Map-OS tem versão para a v2.
- **Backup** do banco e dos arquivos, como em qualquer atualização ([atualizacao.md](atualizacao.md)).
- **Atualize antes para a última 5.x** (5.3.4 ou mais nova). Pelo painel, o atualizador oferece a série antes da v6. Na 5.3.4 a confirmação de versão principal só aparece se a API v1 foi usada nos últimos 90 dias; sem uso, a atualização segue como uma comum, com o aviso e o link deste guia.
- **Quem atualiza por FTP ou por uma 5.x mais antiga** copia os arquivos da v6 por cima: os arquivos que a v6 removeu ficam no servidor até o passo 3 (veja "Arquivos antigos").

## 2. Variáveis do `.env`

Compare o seu `.env` com o `application/.env.example` da v6. Todas as variáveis abaixo são opcionais; sem elas, valem os padrões.

| Variável | O que faz | Padrão |
| --- | --- | --- |
| `API_TOKEN_EXPIRE_TIME` | Validade do access token, em segundos, de 60 a 3600 (valores maiores valem como 3600). Vale para usuários e clientes, que renovam pelo refresh token. | `900` (15 minutos) |
| `API_REFRESH_TOKEN_EXPIRE_TIME` | Por quanto tempo uma sessão parada pode ser renovada. | `2592000` (30 dias) |
| `API_SESSION_MAX_LIFETIME` (nova) | Duração máxima de uma sessão da API, mesmo com renovações. Depois dela, o app pede o login de novo. | `7776000` (90 dias) |

Variáveis que já existiam e **mudaram de comportamento**:

- **`API_ENABLED`:** com `false`, todas as rotas `api/v2` e a documentação em `/api/docs` respondem `404`, inclusive por URL direta de controller.
- **`API_TOKEN_EXPIRE_TIME`:** um valor da v5 fora das opções de Configurações → API (por exemplo `86400`) continua limitado a 1 hora, e a tela mostra "1 hora".

## 3. Migration

Rode a atualização do banco (Configurações → Atualizar → "Atualizar banco de dados"). A v6 tem duas migrations:

| Migration | O que faz |
| --- | --- |
| `create_api_sessoes` | Cria as sessões da API (`api_sessoes`), os refresh tokens rotativos (`api_tokens_renovacao`, só o hash) e os captchas do cadastro pela API (`api_captchas`, cada um vale uma tentativa). Apaga a tabela `api_refresh_tokens` e as colunas `token_versao` da v1: **quem estava logado no app entra de novo**. |
| `create_os_status` | Status da OS configuráveis (veja "Status da OS" abaixo): cria a tabela `os_status` com os 9 status da v5 e troca a coluna de texto `os.status` por `os.status_id`. |

### Arquivos antigos

A troca de arquivos só grava, nunca apaga: controllers e bibliotecas da API v1, helpers e configs antigos continuariam no servidor. O zip da v6 leva a lista `arquivos-removidos.txt`, e o **"Atualizar banco de dados"** (e `php index.php tools migrate`, e `POST /api/v2/sistema/banco`) move esses arquivos para `application/cache/atualizacao/removidos-<versão>-<data>`, sem apagar. Não entram o `.env`, os uploads, `install/` nem `assets/img`. Pode ser repetido sem efeito. Quem atualizou pela 5.3.4 já teve essa limpeza na hora da troca. Enquanto a limpeza não rodar, `/api/v1` já responde `404`.

Entre a troca dos arquivos e o banco atualizado, o painel mostra a tela "Banco de dados desatualizado" (com o botão para quem tem a permissão `cSistema`) e a área do cliente mostra "Sistema em atualização" (`503`).

### Status da OS

Na v6 os status da OS ficam num cadastro (tabela `os_status`) e cada um pertence a uma **etapa** fixa (orçamento, aberta, em andamento, aguardando, finalizada, faturada, cancelada). É a etapa que decide as regras: OS fechada para edição, estoque devolvido no cancelamento, garantia, contadores do painel. Por isso um status pode ser renomeado sem mudar o que ele faz. Sem configurar nada, tudo fica como na v5. O que a migration faz:

- **Status da v5:** os 9 entram com o mesmo nome, ordem e cor. A coluna "mostrar na listagem" de cada status vem da antiga configuração "Status mostrados na listagem de OS" (`os_status_list`), que sai da tela de Configurações.
- **Nomes que não são da lista** (gravados pela API v1 ou por uma integração, como "Em garantia") viram status **inativos**, na etapa aberta. A OS continua mostrando o status dela, e ele aparece nos filtros como "(inativo)". Status vazio ou nulo vira "Sem status".
- **`os.status` vira `os.status_id`**, chave estrangeira para `os_status`. Quem lê o banco direto (relatório próprio, BI, integração por SQL) troca `os.status` por um JOIN: `SELECT os.*, os_status.nome AS status FROM os JOIN os_status ON os_status.id = os.status_id`.
- **Histórico de status** (`os_historico`): passa a guardar os ids (`status_anterior_id`, `status_novo_id`) e a origem de cada mudança (painel, aplicativo, área do cliente, faturamento, fatura excluída). Registros de OS já apagadas, que a v5 deixava para trás, são removidos (a quantidade vai para o log), e apagar uma OS passa a apagar o histórico dela.
- **Configurações novas:** `os_status_inicial` (status de uma OS nova; na v5, "Aberto") e `os_status_faturar` (status aplicado ao Faturar; na v5, "Faturado").
- **Tabelas antigas:** a `os_status` é criada com o mesmo charset e collation da tabela `os`, então funciona em bancos vindos da 4.x em `latin1`.

Depois de atualizar, os status são configurados em **Configurações > Status da OS** (permissão "Configurar sistema", `cSistema`):

- cadastrar, renomear, mudar a cor, ordenar, tirar da listagem sem filtro e desativar;
- a etapa de um status não muda enquanto houver OS nele (crie outro status na etapa nova e passe as OS para ele);
- excluir só um status sem OS e sem histórico; os outros podem ser desativados;
- as etapas aberta, finalizada e cancelada mantêm sempre ao menos um status ativo;
- as **regras**: o status de uma OS nova (fora das etapas faturada e cancelada) e o **status ao faturar** (fora das etapas orçamento e cancelada). Faturar para um status fora da etapa faturada, como "Finalizado", deixa a OS fechada como antes e mostra a marca "Faturada" ao lado do status.

Cada mudança vai para a Auditoria.

Diferenças de comportamento em relação à v5:

- **Excluir a fatura de uma OS** (excluir o lançamento): a OS volta ao status que tinha antes do Faturar, se ninguém mudou o status depois. Se mudou, fica no status atual. Na v5 ela ia sempre para "Finalizado", o que ainda acontece quando o status é da etapa faturada e não há histórico do faturamento (OS faturadas antes da v6).
- **Impressão térmica:** o PIX aparece nos status das etapas orçamento e finalizada, ou seja, também em "Negociação" (na v5, só em "Orçamento" e "Finalizado").

Enquanto a migration não roda, a API responde `503` com `codigo: banco_desatualizado`.

## 4. Quem usa a API

A v2 foi reescrita do zero e **não tem compatibilidade com a v1**. A documentação completa de todas as rotas fica na própria instalação, em `/api/docs` (com a API ligada), e o resumo está em [api.md](api.md).

O que muda para quem integra:

- **Endereço:** tudo em `/api/v2`. As rotas da v1 respondem `404`.
- **Login e renovação:** `POST /auth/login` com `email` e `senha` (antes `password`), `POST /auth/renovar` e `POST /auth/logout`. O access token dura até 1 hora e o refresh token é de uso único: guarde o novo a cada renovação. As sessões ficam listadas em `GET /auth/sessoes`.
- **2FA:** quem tem o 2FA ativo recebe um `desafio` no login e conclui em `POST /auth/login/dois-fatores` (antes, o campo `totp` no login). O 2FA também pode ser ativado pela API.
- **Área do cliente:** `POST /cliente/auth/login` (antes `/client/auth`), com refresh token e sessões como os usuários. Também há cadastro com captcha (uma tentativa por captcha), recuperação de senha e abertura de OS. O cliente vê o mesmo que na área do cliente do painel: sem as observações internas da venda, sem o histórico de status nem as anotações da OS, e sem os dados internos do gateway nas cobranças.
- **Formato:** campos em `snake_case` com nomes próprios da API (`id`, `cliente_id`, `data_inicial`), e não mais as colunas do banco (`idOs`, `clientes_id`, `dataInicial`). Valores em dinheiro vêm como texto com duas casas, e os textos da OS como texto puro.
- **Envelope:** sucesso em `data`, listagens com `meta` (paginação a partir de 1, `por_pagina` até 100). Não existe mais `{status, message, result}`.
- **Erros:** RFC 9457 (`application/problem+json`) com um `codigo` estável e, nos `422`, `erros` por campo.
- **Cobertura:** a v2 cobre todo o painel. Além do que a v1 tinha, há vendas, financeiro, cobranças, relatórios (JSON, PDF e XLSX), termos de garantia, arquivos, usuários, grupos de permissão, emitente, configurações, auditoria, fila de e-mails, backup e atualização do sistema.
- **Permissões:** lidas do banco a cada chamada, como antes. Todas as rotas exigem a mesma permissão da tela equivalente do painel; `GET /emitente` exige `cEmitente`, `vOs` ou `vVenda`.
- **Estoque:** igual ao painel. Incluir um produto sem saldo é recusado (`422`); reabrir uma OS ou venda cancelada debita o estoque mesmo que ele fique negativo.
- **Status da OS:** configuráveis (veja "Status da OS" acima). A OS traz `status` (nome), `status_id` e `etapa`; para decidir regras, use a `etapa`, porque o nome pode ser trocado pelo usuário. `GET /os/opcoes` lista os status (`id`, `nome`, `etapa`, `cor`, `ativo`, `listar`) e os ids do status de uma OS nova e do Faturar. Na entrada, envie `status_id` (ou `status` pelo nome); a listagem filtra por `status`, `status_id` ou `etapa`. O histórico traz os ids e a `origem` de cada mudança.
- **Endereços nas respostas** (`Location`, links de anexos, `servers` do OpenAPI) incluem o `index.php` quando a instalação não tem a regra de rewrite.
- **Limite de requisições** (`API_RATE_LIMIT`) e **CORS** (`API_CORS_ORIGINS`) continuam no `.env`. Login, renovação, captcha e recuperação de senha têm um limite próprio, mais baixo.

## 5. Rollback

Para voltar à 5.x: rode o `down` da `create_os_status` e da `create_api_sessoes`, nessa ordem, ou restaure o backup do banco, e volte os arquivos da 5.x.

- `create_os_status`: volta `os.status` e as colunas de texto do histórico, com os nomes de status atuais (os renomeados na v6 voltam com o nome novo; vazio e nulo voltam como "Sem status"). A origem das mudanças se perde.
- `create_api_sessoes`: recria `api_refresh_tokens` e as colunas `token_versao`, vazias. Os logins feitos pela v2 se perdem; quem usa o app entra de novo.

## 6. Problemas comuns

| Sintoma | Causa e solução |
| --- | --- |
| A área do cliente mostra "Sistema em atualização" | O banco ainda tem migrations pendentes. Entre no painel e clique em "Atualizar banco de dados". |
| Há arquivos em `application/cache/atualizacao/removidos-*` | São os arquivos antigos que a v6 removeu, movidos pela limpeza. Podem ser apagados depois de conferir o sistema. |
| O app ou a integração recebe `404` em `/api/v1` | A API v1 foi removida. Atualize o app para a API v2 (`/api/v2`, documentada em `/api/docs`). |
| A API responde `404` em tudo, inclusive `/api/docs` | `API_ENABLED` está `false`. |
| A API responde `503` com `codigo: chave_insegura` | `API_JWT_KEY` vazia, com menos de 32 caracteres ou igual ao `.env.example`. Gere uma em Configurações → API. |
| A API responde `503` com `codigo: banco_desatualizado` | Há migrations pendentes. Rode a atualização do banco (ou `POST /api/v2/sistema/banco`, com a permissão `cSistema`). |
| Todo mundo precisou entrar de novo no app | Esperado: a `create_api_sessoes` apaga os refresh tokens da v1. |
| Uma OS aparece com um status "(inativo)" ou "Sem status" | O status dela não era um dos 9 da v5 (gravado pela API v1 ou por integração) ou estava vazio. Escolha um status ativo ao editar a OS. |
| Relatório próprio ou integração por SQL quebrou em `os.status` | A coluna virou `os.status_id`; use o JOIN com `os_status` descrito em "Status da OS". |
