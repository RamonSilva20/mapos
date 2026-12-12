# Roadmap Ytech-OS

Legenda: **Planejado** · **Em desenvolvimento** · **Implementado (não testado)** · **Concluído**.
Só se marca *Concluído* depois de testado em execução. Interface criada não conta. Teste escrito e não executado também não conta.

## Etapa 1 — Auditoria
| Item | Situação |
|---|---|
| Auditoria dos projetos (código) | Implementado (parcial: views/JS antigos lidos por amostragem) |
| Auditoria do banco antigo | Concluído, com a ressalva de que o dump não tem dados |
| Relatório e arquitetura | Concluído (`docs/auditoria`, `docs/arquitetura`) |
| Revisão técnica 2 (auditoria independente) | Corrigida no código; **depende de homologação** (`docs/auditoria/REVISAO_2_CORRECOES.md`) |

## Etapa 2 — Checklists
| Funcionalidade | Situação |
|---|---|
| Migrations (estrutura do banco antigo + melhorias; criada × adaptada; conferência final) | Implementado (não testado em banco) |
| Modelos, categorias e perguntas configuráveis | Implementado (não testado) |
| Tipos de resposta (8 do briefing) | Implementado; regras puras com teste escrito (não executado) |
| Checklist de entrada, diagnóstico e saída na OS | Implementado (não testado) |
| Rascunho (primeiro salvamento e salvamentos seguidos), conclusão e imutabilidade | Implementado; teste de model escrito (não executado) |
| Falha em gravação com rollback | Implementado; teste de model escrito (não executado) |
| Snapshot do modelo (histórico preservado) | Implementado; teste escrito (não executado) |
| Registros do sistema antigo (snapshot reconstruído, etapa não informada) | Implementado; teste de helper/model/migration escrito (não executado) |
| Identificação do técnico, data e hora | Implementado (não testado) |
| Impressão e via do cliente (observação interna por padrão) | Implementado; filtro da via com teste escrito (não executado) |
| Permissões (`vOs` em tudo que toca OS) e logs de auditoria | Implementado; teste de permissões escrito (não executado) |
| Fotografias por pergunta e fotos gerais | Implementado (não testado); módulo JS **testado** (`checklists.test.mjs`) |
| PDF pelo servidor (mPDF) com fotos e via do cliente | Implementado (não testado) |
| Proteção do histórico na exclusão de OS, API e cliente | Implementado; **decisão a homologar** |
| Documento na área do cliente | **Planejado** |
| Importação de dados reais do banco antigo | **Planejado** (depende de dump com dados) |

## Etapa 3 — Sucatas
**Planejado.** Não iniciar antes do aceite dos checklists.

## Testes
| Teste | Situação |
|---|---|
| `tests/js/*.mjs` (inclui 14 novos dos módulos de checklists) | **Executado: 204 aprovados, 0 falhas** |
| `tests/Unit/ChecklistHelperTest.php` (38 métodos) | Escrito; **não executado** (sem PHP no ambiente de desenvolvimento) |
| `tests/Unit/ChecklistModelTest.php` (27, SQLite) | Escrito; **não executado** |
| `tests/Unit/ChecklistPermissoesTest.php` (10) | Escrito; **não executado** |
| `tests/Unit/ChecklistMigrationTest.php` (13, MariaDB/MySQL de teste) | Escrito; **não executado** (precisa de `MAPOS_TEST_MYSQL_*`; sem isso é pulado) |
| `PermissionsMapTest`, `UsuariosPermissoesTest`, `check-escape`, `check-inline-script` | Devem ser rodados: o mapa, o catálogo e as views novas entram neles |
| `composer format`, `composer test`, `composer analyse` | **Não executados** (sem PHP/Composer no ambiente) |
| `npm ci`, `npm run build` | **Falharam/não executados** (sem rede) |
| Testes de controller de ponta a ponta (HTTP) | A fazer |

## Problemas encontrados
- Dump do banco antigo sem dados; mPDF e PHP 8.5 não verificáveis no ambiente de análise.
- O dump antigo veio de um servidor com PHP 8.4.27; o destino roda PHP 8.5 (confirmado).
- Credenciais reais dentro do zip do projeto antigo (trocar).
- Na primeira entrega: `excluir()` sem `vOs`; `down()` destrutivo; `affected_rows()` no salvamento; registros antigos sem snapshot e com etapa inventada; observações internas na via do cliente; exclusão de OS apagando o histórico. Todos corrigidos na revisão 2.

## Arquivos modificados
Ver `docs/auditoria/RELATORIO_AUDITORIA.md`, seção I, e `docs/auditoria/REVISAO_2_CORRECOES.md`.

## Migrations criadas
`20261209100000_create_checklists.php`, `20261209110000_add_checklist_fotos.php`.

## Pendências
Rodar a suíte PHP e a de migration; build dos assets; teste manual de fotos e PDF; conferir registros reais antigos numa **cópia** do banco; decisão sobre a proteção do histórico; decisão sobre `clientes.observacoes_internas`; área do cliente.
