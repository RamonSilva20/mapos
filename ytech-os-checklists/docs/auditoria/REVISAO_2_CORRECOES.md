# Revisão técnica 2 — Módulo de Checklists (Ytech-OS)

Segunda revisão, a partir da auditoria independente do `ytech-os-checklists.zip` (entregas 1 e 2).
A arquitetura e as funcionalidades foram preservadas; o que mudou está listado abaixo. Cada ponto da auditoria foi **conferido no código antes de ser corrigido**.

## Estado dos testes (leia primeiro)

| Verificação | Resultado |
|---|---|
| `node --test tests/js/*.mjs` | **Executado: 204 aprovados, 0 falhas** (190 que já existiam + 14 novos de `checklists.test.mjs`) |
| `node --check` nos módulos JS | **Executado: ok** |
| Conferências estáticas próprias (chaves e parênteses balanceados nos PHP; ecos sem `e()` e `<script>` inline nas views; mapa de permissões × corpo do controller) | **Executadas: ok** (não substituem os scripts do projeto) |
| `composer format`, `composer test`, `composer analyse` | **Não executados**: o ambiente não tem PHP nem Composer |
| `php scripts/check-escape.php`, `php scripts/check-inline-script.php` | **Não executados** (precisam de PHP) |
| `npm ci` | **Falhou**: sem acesso à rede (`ENOTFOUND registry.npmjs.org`); instalou só parte dos pacotes |
| `npm run build` | **Não executado**: `tailwindcss` não foi instalado pelo `npm ci` |
| `ChecklistHelperTest` (38 métodos), `ChecklistModelTest` (27), `ChecklistPermissoesTest` (10) | **Escritos, não executados** (PHPUnit) |
| `ChecklistMigrationTest` (13) | **Escrito, não executado**: exige MariaDB/MySQL de teste (`MAPOS_TEST_MYSQL_*`); sem isso aparece como *pulado* |

Nada do PHP foi executado, e nada está marcado como concluído por causa disso.

## 1. Permissões

- **Confirmado:** `excluir()` só checava `dChecklist`.
- **Corrigido:** `excluir()` agora exige `dChecklist` **e** `vOs`, antes de ler qualquer dado; `permissions_map.php` atualizado (`'excluir' => ['todas' => ['dChecklist', 'vOs']]`).
- **Varredura:** todo método que lê ou altera dados de uma OS ou de um checklist dela exige `vOs` (`daOs`, `iniciar`, `preencher`, `visualizar`, `imprimir`, `pdf`, `foto`, `enviarFoto`, `excluirFoto`, `excluir`); modelos e categorias exigem só `cChecklist`.
- **Testes:** `ChecklistPermissoesTest` confere, método a método, mapa e corpo contra uma tabela explícita; confere que nenhuma consulta vem antes das checagens; e que a aba da OS depende de `vChecklist`.

## 2. Migration

- **Confirmado:** o `down()` apagava as tabelas sem distinguir as criadas das adaptadas; as chaves antigas eram achadas por nome; o índice único das respostas não era garantido em banco antigo; comandos com erro podiam passar em silêncio com `db_debug` desligado.
- **Corrigido** (migrations 1 e 2 reescritas no lugar, porque ainda não tinham sido liberadas):
  - **Tabela criada × adaptada:** toda tabela criada leva uma marca no `COMMENT`. O `down()` só apaga tabela com a marca, e se estiver vazia (exceto categorias); tabela do banco antigo e as colunas acrescentadas nela nunca são apagadas.
  - **Comandos conferidos:** cada comando passa por `sql()`, que vira exceção qualquer falha, seja `false` do CodeIgniter ou exceção do `mysqli` (PHP 8.1+).
  - **Chaves pela estrutura:** achadas por tabela, coluna e tabela referenciada, não pelo nome; as erradas ou repetidas saem **antes** de alterar a coluna que prendem (no banco antigo `preenchidoPor` é `NOT NULL` com `CASCADE`), e as certas entram depois.
  - **Índices:** o único `(idOsChecklist, idItem)` é criado, com checagem de duplicidade; havendo duplicadas, **para sem alterar dados** e diz quais.
  - **Enum:** `conformidade` é acrescentado aos valores que a tabela já tem, sem trocar a lista.
  - **Conferência final** (`conferirEstrutura`): tabelas, colunas, enum, nulos, índices, regra de cada chave, ausência de chave em `idItem`, e nenhum registro sem snapshot. Só ela libera a concessão das permissões. Falhando, lança exceção, a versão não é gravada e a migration pode ser repetida.
- **Testes** (`ChecklistMigrationTest`, banco real): banco vazio; idempotência; banco com a estrutura antiga **extraída do dump** (`tests/Support/checklist_legado.sql`, sem dados); chave antiga com outro nome; comportamento das chaves; `down()` sem tocar no banco antigo; duplicidade que interrompe; execução parcial que não é considerada sucesso e é repetível; falha com `db_debug` desligado.

## 3. Compatibilidade com checklists antigos

- **Confirmado:** o registro antigo não tinha snapshot (a tela o tratava como "não encontrado"), a etapa seria gravada como `entrada` (inventada) e a tela da OS não listaria etapa desconhecida.
- **Estratégia** (sem inventar história; ver `docs/modulos/checklists/README.md`):
  - O snapshot dos registros antigos é **reconstruído** a partir do modelo atual, **só com as perguntas que têm resposta** (a resposta prova que a pergunta existia), e marcado `reconstruido`. Pergunta sem resposta não entra. Resposta que aponta para pergunta que não existe mais ganha uma pergunta "não encontrada", para não sumir.
  - Etapa = `nao_informada`; versão do modelo = 0; nada é marcado como visível ao cliente nem como aceitando fotos; data de conclusão e quem concluiu ficam vazios.
  - Preenchido na migration (`preservarRegistrosAntigos`) e, como rede de segurança, na leitura (`snapshotDoPreenchimento`), nunca para rascunho.
  - A tela avisa que é registro reconstruído; a tela da OS lista os antigos numa seção própria; a via do cliente de um registro antigo mostra uma mensagem em vez de ficar vazia sem explicação.
- **Testes:** helper, model (leitura reconstruída sem gravar) e migration (snapshot, etapa, técnico, dados intactos).

## 4. Gravação de rascunhos

- **Confirmado:** `salvarPreenchimento()` decidia o sucesso por `affected_rows() > 0`. O MySQL devolve 0 quando o `UPDATE` não altera valores, o que ocorre no primeiro salvamento ou em salvamentos seguidos no mesmo segundo.
- **Corrigido:** transação manual com a linha travada (`SELECT ... FOR UPDATE` no MySQL), status conferido antes, `UPDATE` ainda com `status = 'rascunho'`, e cada consulta conferida. `excluirRascunho()` ganhou a mesma estrutura, apagando respostas e fotos na transação. `salvarModelo()` também passou a ser transacional e conferido. Erros de consulta viram retorno `false` e `ROLLBACK`; o `db_debug` é restaurado.
- **Testes** (SQLite, `ChecklistModelTest`): primeiro salvamento imediato; três salvamentos seguidos sem mudança; um banco de teste que **sempre devolve `affected_rows() = 0`** (como o MySQL) para provar que nada depende disso; substituição de respostas; conclusão; imutabilidade; exclusão de rascunho; falha no meio (aviso do SQLite e exceção) com rollback completo; falha ao criar e ao editar modelo sem deixar pela metade.

## 5. Via do cliente

- **Confirmado:** a observação de cada pergunta visível saía na via do cliente sem nenhuma marcação.
- **Corrigido:**
  - A observação é **interna por padrão**. O técnico a marca com "Mostrar esta observação na via do cliente" (só em perguntas visíveis ao cliente). Coluna nova `os_checklist_respostas.observacaoCliente`.
  - `checklistMontarVia()` é a única porta que alimenta a impressão e o PDF: na via do cliente, as perguntas internas, as respostas delas, as observações não marcadas, as observações gerais e as fotos gerais **nem chegam às views**.
- **Testes:** `ChecklistHelperTest` serializa a via do cliente e confere que nenhum texto interno aparece, e que o registro original não é alterado.

## 6. Histórico e exclusão de OS

- **Avaliação:** a chave `os_checklist.idOs` era `CASCADE`: excluir a OS apagava os checklists concluídos, as respostas e as linhas das fotos (e deixava os arquivos no disco). Isso acontece por **três caminhos**: tela da OS, API (`OsController::delete`) e exclusão de cliente (`removeClientOs`).
- **Proposta implementada** (menor mudança que protege o histórico):
  - A chave passa a `RESTRICT`.
  - Checklist **concluído** é histórico: a exclusão da OS (e a do cliente dono dela) é recusada com mensagem clara. Os três caminhos chamam `Checklists_model::bloqueioDeExclusaoDeOs()` **antes** de alterar qualquer coisa.
  - **Rascunho** não é histórico: sai junto com a OS, com respostas, fotos e **arquivos** (`removerRascunhosDasOs()`), logo antes de a OS ser apagada.
  - Alterações no núcleo: um bloco de poucas linhas em `Os::excluir`, em `api/v1/OsController::delete` e em `Clientes::excluir`, no mesmo padrão das recusas que já existiam (cobrança, fatura baixada).
- **Justificativa e custo:** o histórico dos checklists é requisito do projeto. O custo é que uma OS (ou cliente) com checklist concluído não se exclui mais; deve-se cancelar a OS. **Isso exige decisão do responsável** (ver "Para homologar").
- **Testes:** model (bloqueio por OS e por lista de OS; rascunhos saem; arquivos apagados; outra OS intacta), permissões (ordem das chamadas nos três pontos) e migration (o banco recusa excluir OS/modelo usados; excluir técnico ou pergunta não apaga histórico).

## Arquivos

**Novos:** `tests/Unit/ChecklistModelTest.php`, `ChecklistPermissoesTest.php`, `ChecklistMigrationTest.php`, `tests/Support/checklist_legado.sql`, `tests/js/checklists.test.mjs`, este relatório.

**Alterados no módulo:** migrations `20261209100000` e `20261209110000` (reescritas), `helpers/checklist_helper.php`, `models/Checklists_model.php`, `controllers/Checklists.php`, views `os`, `preencher`, `visualizar`, `imprimir`, `pdf`, `partes/resposta`, `assets/js/modules/checklists/modelo.js` e `fotos.js`, `tests/Unit/ChecklistHelperTest.php`, `config/permissions_map.php`, `docs/*`.

**Alterados no núcleo (novidade desta revisão):** `controllers/Os.php`, `controllers/api/v1/OsController.php`, `controllers/Clientes.php` (a proteção do histórico). O diff está em `alteracoes-em-arquivos-existentes.patch`.

## Para homologar (depende de execução ou de decisão)

1. Rodar `composer test` e `composer analyse` com PHP 8.5; rodar `scripts/check-escape.php` e `check-inline-script.php`; corrigir o que `composer format` reformatar.
2. Rodar o `ChecklistMigrationTest` contra um MariaDB/MySQL **de teste** (variáveis `MAPOS_TEST_MYSQL_*`; o teste cria e apaga um banco próprio). Se alguma migration antiga já foi aplicada num banco de teste, **recrie esse banco**: as migrations 1 e 2 foram corrigidas no lugar.
3. Conferir num banco de homologação com **cópia** do banco antigo: o snapshot reconstruído dos registros reais, a tela da OS e a via do cliente deles. O dump enviado não tinha dados, então esse cenário só foi testado com dados falsos.
4. `npm ci && npm run build` com rede.
5. **Decisão:** manter a proteção (OS e cliente com checklist concluído não são excluídos) ou voltar a `CASCADE`. Há implicação de LGPD: se for preciso excluir os dados de um cliente, o checklist concluído hoje bloqueia. Se a decisão for apagar, é uma rotina deliberada e auditada, não o cascade silencioso.
6. Teste manual de fotos e PDF (roteiro no `LEIA-ME.md`).
