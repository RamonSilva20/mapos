# Relatório de auditoria — Ytech-OS

Base: dois projetos enviados em `.zip` e um dump SQL **somente de estrutura** (sem nenhum `INSERT`).
Nada foi executado: a auditoria é por leitura de código e de SQL. O ambiente de análise não tem PHP nem MySQL.

## A. Resumo dos projetos

| | MapOS novo | MapOS antigo (Ytech) |
|---|---|---|
| Versão | 5.3.1 (10/11/2026) | 4.52.0 (fev/2025) |
| Arquivos | 705 (sem `vendor`) | 5.350 (com `vendor`, anexos e uploads reais) |
| PHP exigido | >= 8.5 | 4.x |
| Front-end | Tailwind v4, componentes próprios, Alpine, sem jQuery/Bootstrap | jQuery/Bootstrap (tema Matrix) |
| Permissões | `config/permissions_map.php` (método fora do mapa é negado) | checagem dentro de cada método |
| Banco | só por migrations | `banco.sql` + migrations |

O zip do antigo contém `.env` e `database.php` com credenciais preenchidas. Os valores não foram copiados para nenhum documento; recomenda-se trocar essas credenciais.

## B. Diferenças entre as versões

- Mais de 40 versões de distância; o novo tem 14 migrations que o antigo não tem.
- Controllers só no novo: `Componentes` (catálogo, apenas em `development`) e `Csp`.
- Controllers só no antigo: `Checklist`, `Sucatas` (e seus models e views).
- Models, helpers, libraries e hooks: nenhum arquivo extra no antigo além dos de Checklist e Sucatas.

## C. Funcionalidades personalizadas encontradas

1. **Checklist** — modelos com itens ordenados, aplicação à OS, visualização e impressão; aba na tela da OS.
   Tabelas: `checklist_models`, `checklist_items`, `os_checklist`, `os_checklist_respostas`.
2. **Sucatas** — cadastro, edição, listagem, busca e relatório simples. Tabela: `sucatas`.
3. **Campo `clientes.observacoes_internas`** — nota interna no cadastro de cliente (controller e 3 views). Fora do escopo desta etapa; decisão pendente.

Não encontrei, no código nem no banco: RMA, conta corrente com movimentações, movimentação de estoque, tabela de fornecedores (só a flag `clientes.fornecedor`), componentes retirados de sucata, laudo, autorização do cliente.

## D. O que pode ser reaproveitado

- **A estrutura das tabelas** de checklist (nomes e colunas), mantida na migration `20261209100000_create_checklists.php`, para que dados reais possam ser importados depois com mapeamento mínimo.
- A ideia: modelos com itens ordenados, aplicados à OS, com impressão.

## E. O que foi reconstruído

- **Checklist:** reconstruído (ver `docs/modulos/checklists/README.md`). Motivos: o histórico apontava para o modelo vivo (editar o modelo mudava o passado), as chaves `ON DELETE CASCADE` apagavam respostas, não havia transação, validação, rascunho nem etapas, e as views eram do tema 4.x.
- **Sucatas:** a reconstruir (próximo módulo). O código antigo cobre uma fração do escopo.

## F. Auditoria comparativa dos bancos

Ver `docs/banco-de-dados/COMPARATIVO_BANCO_ANTIGO.md`.

## G. Dependências técnicas

- mPDF já está no `composer.json` do novo (PDF dos relatórios).
- Nenhuma biblioteca nova foi adicionada pelo módulo de checklists.
- PHP >= 8.5 no destino: **confirmado pelo responsável** (o PHP 8.4.27 do cabeçalho do dump é do servidor antigo).

## H. Riscos de compatibilidade

1. ~~PHP 8.5 vs 8.4.27~~ — resolvido: o destino roda PHP 8.5.
2. Valores monetários em `varchar` no antigo (`lancamentos.valor`, `produtos_os`, `servicos_os`, `itens_de_vendas`, `vendas.valorTotal`) contra `decimal(10,2)` no novo — qualquer importação exige conversão e validação.
3. `vendas.garantia` é `varchar(45)` no antigo e `int` no novo.
4. A tabela legada `pagamento` ainda existe no dump antigo; a migration oficial de 2021 a remove. Indica banco com migrations não aplicadas (inferência; a tabela `migrations` veio vazia).
5. Os assets compilados (`assets/dist`) precisam ser reconstruídos (`npm ci && npm run build`) porque as views novas usam classes Tailwind que talvez não estejam no CSS commitado.

## I. Arquivos criados ou alterados (módulo de checklists)

Criados: migrations `20261209100000_create_checklists.php` e `20261209110000_add_checklist_fotos.php`, `helpers/checklist_helper.php`, `models/Checklists_model.php`, `controllers/Checklists.php`, `views/checklists/*` (modelos, formulario_modelo, categorias, os, preencher, visualizar, imprimir, pdf, partes/pergunta, partes/resposta, partes/fotos), `assets/js/modules/checklists/modelo.js` e `fotos.js`, `tests/Unit/ChecklistHelperTest.php`.

Alterados (mínimo): `controllers/Os.php`, `controllers/api/v1/OsController.php` e `controllers/Clientes.php` (proteção do histórico, ver `REVISAO_2_CORRECOES.md`), `config/permissions_map.php`, `helpers/usuarios_helper.php` (catálogo de permissões), `helpers/layout_helper.php` (item de menu), `views/os/partes/abas.php` (aba Checklists), `config/form_validation.php` (grupo `checklist_modelo`), `docs/migracao-4x-para-5.md`.

## J. Arquitetura

Ver `docs/arquitetura/ARQUITETURA_YTECH.md`.

## K. Plano

1. Checklists — implementado; falta testar em ambiente com PHP 8.5 (ver Roadmap).
2. Sucatas — após o aceite dos testes de checklists.

## L. Testes necessários

Ver `docs/ROADMAP_YTECH.md` (seção Testes).
