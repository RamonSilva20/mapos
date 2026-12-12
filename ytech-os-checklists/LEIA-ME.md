# Ytech-OS — módulo de Checklists (entrega 3: revisão técnica 2)

Copie o conteúdo desta pasta para a raiz do MapOS 5.3.1 (os caminhos já são os do projeto).
Os 9 arquivos existentes que foram alterados estão incluídos já alterados, e o diff deles está em `alteracoes-em-arquivos-existentes.patch`
(se preferir não sobrescrever, aplique o patch: `git apply alteracoes-em-arquivos-existentes.patch`).
Três deles são do núcleo (`Os.php`, `api/v1/OsController.php`, `Clientes.php`): são a proteção do histórico, descrita em `docs/auditoria/REVISAO_2_CORRECOES.md`.

Leia primeiro: `docs/auditoria/REVISAO_2_CORRECOES.md` (o que foi corrigido, o que foi testado de verdade e o que falta homologar).

## Estado

- **Executado:** `node --test tests/js/*.mjs` → 204 aprovados (inclui 14 novos). Conferências estáticas próprias nos PHP e nas views.
- **Escrito e NÃO executado** (o ambiente de desenvolvimento não tem PHP, Composer nem rede): todos os testes PHP, `composer format/test/analyse`, `check-escape.php`, `check-inline-script.php`, `npm ci`, `npm run build`.

## Antes de usar

1. `composer format && composer test && composer analyse`
2. `php scripts/check-escape.php` e `php scripts/check-inline-script.php`
3. `npm ci && npm run build` e commitar `assets/dist`; `npm run test:js`
4. **Migrations só num banco de teste.** Se você já rodou as versões anteriores das duas migrations num banco de teste, **recrie esse banco**: elas foram corrigidas no lugar.
5. Teste das migrations contra um MariaDB/MySQL **de teste** (ele cria e apaga um banco próprio; nunca aponte para produção):
   `MAPOS_TEST_MYSQL_HOST=127.0.0.1 MAPOS_TEST_MYSQL_USER=root MAPOS_TEST_MYSQL_PASS=... composer test`
   Sem essas variáveis, `ChecklistMigrationTest` aparece como *pulado*.
6. Conceder as permissões novas aos grupos em Configurações > Permissões (o Administrador recebe pela migration).
7. Num banco de **homologação com cópia** do banco antigo: abrir os checklists antigos (aparecem como "Registros do sistema antigo", reconstruídos e avisados).

## Decisão pendente

Excluir uma OS (tela ou API) ou um cliente que tenha checklist **concluído** agora é recusado. Para voltar ao comportamento anterior (apagar em cascata) é preciso reverter a chave `os_checklist.idOs` para `CASCADE` e remover as chamadas a `bloqueioDeExclusaoDeOs`/`removerRascunhosDasOs` nos três arquivos do núcleo. Há implicação de LGPD; ver o relatório.

## Teste manual de fotos e PDF

- `STORAGE_PATH` existe e o PHP consegue gravar nele; extensão **GD** ativa.
- Modelo com pergunta "Aceita fotos" > iniciar o checklist na OS > enviar 2 JPG e 1 PNG: as miniaturas aparecem sem recarregar e as respostas digitadas continuam na tela.
- Arquivo com extensão trocada (`.txt` renomeado para `.jpg`) é recusado; foto acima de 1600 px sai reduzida.
- Concluir: fotos não podem mais ser enviadas nem excluídas.
- `checklists/pdf/{id}` e `?via=cliente`: na via do cliente só perguntas visíveis, só observações marcadas, sem fotos gerais nem observações internas.
- `checklists/foto/{id}` sem login, ou sem `vChecklist`/`vOs`, não entrega a imagem.
- Excluir um rascunho com fotos apaga os arquivos em `STORAGE_PATH/checklists/`.
