# Comparativo: banco antigo (dump) × banco novo (baseline + migrations)

Fonte: `ytechcom_mapos.sql` (phpMyAdmin 5.2.3, MariaDB 10.6.28, PHP 8.4.27). **Apenas estrutura: nenhum `INSERT`.**
Não há views, triggers, procedures, eventos nem funções. A tabela `migrations` veio vazia, então o nível de migration do banco antigo é desconhecido.

Limite desta comparação: o banco novo foi lido pelo `banco.sql` (baseline). As migrations do 5.x não puderam ser executadas aqui, então tabelas e colunas criadas por elas não entram abaixo.

## Tabelas só no banco antigo

| Tabela | Origem |
|---|---|
| `checklist_models`, `checklist_items`, `os_checklist`, `os_checklist_respostas` | personalizada (Ytech) |
| `sucatas` | personalizada (Ytech) |
| `pagamento` | legada do MapOS; removida por migration oficial de 2021 |

## Campo personalizado em tabela padrão

- `clientes.observacoes_internas` (usado no controller e em três views do antigo).

## Diferenças de tipo em tabelas padrão

- `varchar` no antigo × `decimal(10,2)` no novo: `itens_de_vendas.subTotal/preco`, `lancamentos.valor`, `produtos_os.preco/subTotal`, `servicos_os.preco/subTotal`, `vendas.valorTotal`.
- `vendas.garantia`: `varchar(45)` × `int`.

## Integridade das tabelas de checklist (antigo)

- `os_checklist_respostas.idItem → checklist_items` com `ON DELETE CASCADE`: excluir um item apagava respostas.
- `os_checklist.idChecklist → checklist_models` e `preenchidoPor → usuarios` com `ON DELETE CASCADE`: excluir o modelo ou o técnico apagava checklists.
- `tipoResposta` era `enum('boolean','texto','numero','selecao_unica','selecao_multipla')`.

## Tabela `sucatas` (antigo)

16 colunas. Tem `os_id` e `numero_os`, e `data_entrada` e `dataEntrada` (duplicadas). Status: Disponível, Atribuído, Processado, Descartado. Componentes em texto livre (`componentes_aproveitaveis`). Sem cliente, série, técnico, diagnóstico, motivo, laudo nem fotos.

## Estruturas pedidas na auditoria

| Estrutura | Situação |
|---|---|
| Checklists, Sucatas | existem (insuficientes para o escopo) |
| Produtos, OS, Garantias, Financeiro, Usuários e permissões | padrão do MapOS |
| Estoque | só `produtos.estoque` |
| Fornecedores | só a flag `clientes.fornecedor` |
| Movimentação de estoque, RMA, conta corrente com movimentações | **não existem** |

## Como a migration nova usa isso

`20261209100000_create_checklists.php` mantém os nomes e colunas das quatro tabelas de checklist, adiciona colunas e o valor `conformidade` do enum, e troca as chaves destrutivas. Se as tabelas do banco antigo já existirem, ela só ajusta o que falta, sem apagar dados.
