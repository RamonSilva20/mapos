# Arquitetura do Ytech-OS

Princípio: seguir o MapOS 5.x sem tocar no núcleo além do necessário. Cada módulo Ytech é um conjunto de arquivos próprios mais edições mínimas e documentadas em arquivos de configuração.

## Camadas de um módulo

| Camada | Local | Observação |
|---|---|---|
| Migration | `application/database/migrations/` | versionada, idempotente, sem editar `banco.sql` |
| Regras puras | `application/helpers/<modulo>_helper.php` | sem banco nem sessão; é o que os testes unitários cobrem |
| Dados | `application/models/<Modulo>_model.php` | Query Builder; transação quando grava mais de uma tabela |
| Controller | `application/controllers/<Modulo>.php` | `checkPermission` literal em cada método público |
| Views | `application/views/<modulo>/` | componentes da v5, `e()` em tudo, sem `<script>` |
| JS | `assets/js/modules/<modulo>/` | módulo ES ligado por `js_module()` |
| Permissões | `config/permissions_map.php` + `helpers/usuarios_helper.php` | |
| Testes | `tests/Unit/` | |

## Pontos de integração com o núcleo (checklists)

1. `permissions_map.php`: bloco `Checklists`.
2. `usuarios_helper.php`: módulo `Checklist` (v/a/e/d) e `cChecklist`.
3. `layout_helper.php`: um item em Configurações.
4. `views/os/partes/abas.php`: uma aba que leva a `checklists/daOs/{OS}`.
5. `config/form_validation.php`: grupo `checklist_modelo`.
6. `controllers/Os.php`, `controllers/api/v1/OsController.php` e `controllers/Clientes.php`: proteção do histórico na exclusão de OS e de cliente (poucas linhas cada).
7. Migration: concede as permissões novas ao grupo Administrador (`permissoes.idPermissao = 1`), que não tem atalho no código.

## Decisões

- **Snapshot em vez de versionamento de modelo.** Ao iniciar um checklist, o modelo e as perguntas são copiados para `os_checklist.snapshot` (JSON). Tela, impressão e respostas usam só o snapshot. Resultado: editar ou excluir itens do modelo nunca altera o histórico, sem tabelas de versão.
- **Respostas sem FK para `checklist_items`.** O `idItem` só tem sentido dentro do snapshot.
- **Concluído é imutável.** O `UPDATE ... WHERE status = 'rascunho'` garante isso mesmo com duas telas abertas. Para refazer, inicia-se um novo checklist; o histórico fica.
- **Modelo usado não se exclui, desativa-se.** `os_checklist.idChecklist` é `RESTRICT`.
- **Técnico preservado por nome.** `preenchidoPor` é `SET NULL` e `tecnicoNome` guarda o nome, então excluir o usuário não apaga nem anonimiza o histórico.
- **Via do cliente.** Cada pergunta tem `visivelCliente`; a via do cliente omite as marcadas como internas e as observações gerais.
- **Transação conferida.** `Checklists_model::transacao()` desliga o `db_debug` durante o trabalho, confirma só se nada falhou e desfaz em qualquer falha ou exceção. O sucesso de uma gravação não depende de `affected_rows()` (o MySQL devolve 0 quando o `UPDATE` não muda nada).
- **Migration conferida e reversível com segurança.** Tabela criada leva marca no `COMMENT`; o `down()` só apaga as marcadas e vazias; tabela do banco antigo nunca é apagada. Chaves são achadas pela estrutura, não pelo nome. `conferirEstrutura()` decide o sucesso.
- **Registros antigos reconstruídos, nunca inventados.** Ver o README do módulo.
- **Via do cliente por uma porta só.** `checklistMontarVia()` filtra; as views só renderizam o que recebem.
- **Histórico × exclusão de OS.** `os_checklist.idOs` é `RESTRICT`; os três caminhos que apagam OS chamam o model antes de alterar qualquer coisa. Mudança no núcleo pequena e justificada.
- **Tabela nova justificada:** `checklist_categorias` (categorias cadastráveis sem programação). Todas as outras são as do banco antigo.

## Próximo módulo: Sucatas (plano, sem código ainda)

Tabelas previstas, reaproveitando `sucatas` do banco antigo: estender `sucatas` (cliente, série, diagnóstico, motivo, técnico, status de 7 valores), e criar `sucata_componentes`, `sucata_autorizacoes`, `sucata_anexos` e a movimentação de estoque (`estoque_movimentacoes`, que não existe no MapOS). A entrada no estoque exige conferência e aprovação, numa transação, com índice único contra duplicidade. Detalhar e validar com o responsável antes de implementar.
