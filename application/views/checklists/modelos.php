<?php
/**
 * Listagem dos modelos de checklist (Ytech-OS), no padrão de clientes/clientes.php:
 * filtros na URL, data-table, empty-state para "nada ainda" e "nada encontrado",
 * paginação que mantém os filtros e exclusão em modal-confirm.
 *
 * @var list<object>          $results
 * @var array<string, string> $filtros
 * @var int                   $total
 * @var array                 $paginacao
 * @var list<object>          $categorias
 */
$temFiltro = $filtros !== [];

$opcoesCategoria = [];
foreach ($categorias as $categoria) {
    $opcoesCategoria[(string) $categoria->nome] = (string) $categoria->nome;
}

$colunas = [
    ['label' => 'Modelo', 'class' => 'min-w-40', 'render' => fn ($m) => component('link', ['label' => $m->nomeModelo, 'href' => site_url('checklists/editarModelo/' . $m->idChecklist), 'class' => 'font-medium'])],
    ['label' => 'Categoria', 'nowrap' => true, 'hide_until' => 'md', 'render' => fn ($m) => (string) ($m->tipoEquipamento ?? '')],
    ['label' => 'Etapa', 'nowrap' => true, 'render' => fn ($m) => checklistEtapaRotulo((string) $m->etapa)],
    ['label' => 'Perguntas', 'align' => 'right', 'nowrap' => true, 'hide_until' => 'md', 'render' => fn ($m) => (string) (int) $m->itens],
    ['label' => 'Usos', 'align' => 'right', 'nowrap' => true, 'hide_until' => 'xl', 'render' => fn ($m) => (string) (int) $m->usos],
    ['label' => 'Situação', 'nowrap' => true, 'render' => fn ($m) => component('pill-status', (int) $m->ativo === 1 ? ['label' => 'Ativo', 'variant' => 'success'] : ['label' => 'Inativo', 'variant' => 'neutral'])],
    ['label' => 'Ações', 'align' => 'right', 'nowrap' => true, 'render' => function ($m) {
        $acoes = [
            component('button', ['label' => 'Editar ' . $m->nomeModelo, 'icon' => 'pencil', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'href' => site_url('checklists/editarModelo/' . $m->idChecklist)]),
        ];
        // Modelo já usado em OS não se exclui (o histórico aponta para ele): desativa-se no formulário.
        if ((int) $m->usos === 0) {
            $acoes[] = component('button', ['label' => 'Excluir ' . $m->nomeModelo, 'icon' => 'trash-2', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'class' => 'hover:text-danger-ink', 'attrs' => [
                'data-modal-abrir' => 'excluir-modelo',
                'data-valor-id' => (string) $m->idChecklist,
                'data-valor-nome' => $m->nomeModelo,
            ]]);
        }

        return $acoes;
    }],
];

$vazio = $temFiltro
    ? component('empty-state', [
        'title' => 'Nenhum modelo encontrado',
        'message' => 'Nada corresponde aos filtros. Confira a busca ou limpe os filtros.',
        'icon' => 'search-x',
        'action' => component('button', ['label' => 'Limpar filtros', 'variant' => 'outline', 'href' => site_url('checklists/modelos')]),
        'class' => 'border-0',
    ])
    : component('empty-state', [
        'title' => 'Nenhum modelo de checklist',
        'message' => 'Crie um modelo para cada tipo de equipamento e etapa (entrada, diagnóstico ou saída).',
        'icon' => 'file-text',
        'action' => component('button', ['label' => 'Criar modelo', 'icon' => 'plus', 'variant' => 'outline', 'href' => site_url('checklists/adicionarModelo')]),
        'class' => 'border-0',
    ]);
?>
<div class="flex flex-col gap-4 pt-2 pb-8">
    <header class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="font-display text-heading-xl text-text">Modelos de checklist</h1>
            <p class="text-caption text-muted" aria-live="polite">
                <?= e(($total === 1 ? '1 modelo' : number_format($total, 0, ',', '.') . ' modelos') . ($temFiltro ? ($total === 1 ? ' encontrado' : ' encontrados') . ' com os filtros' : '')) ?>
            </p>
        </div>
        <?= component('button', ['label' => 'Categorias', 'icon' => 'copy', 'variant' => 'outline', 'href' => site_url('checklists/categorias')]) ?>
    </header>

    <form method="get" action="<?= e(site_url('checklists/modelos')) ?>" role="search" aria-label="Filtrar modelos" class="grid items-end gap-3 rounded-xl border border-border bg-surface p-4 sm:grid-cols-[minmax(0,1fr)_11rem_11rem_9rem_auto]">
        <?= component('input', ['name' => 'pesquisa', 'label' => 'Buscar', 'type' => 'search', 'value' => $filtros['pesquisa'] ?? null, 'placeholder' => 'Nome ou descrição', 'attrs' => ['maxlength' => 100]]) ?>
        <?= component('select', ['name' => 'categoria', 'label' => 'Categoria', 'placeholder' => 'Todas', 'options' => $opcoesCategoria, 'selected' => $filtros['categoria'] ?? null]) ?>
        <?= component('select', ['name' => 'etapa', 'label' => 'Etapa', 'placeholder' => 'Todas', 'options' => CHECKLIST_ETAPAS_DO_MODELO, 'selected' => $filtros['etapa'] ?? null]) ?>
        <?= component('select', ['name' => 'situacao', 'label' => 'Situação', 'placeholder' => 'Todas', 'options' => ['ativo' => 'Ativos', 'inativo' => 'Inativos'], 'selected' => $filtros['situacao'] ?? null]) ?>
        <div class="flex gap-2">
            <?= component('button', ['label' => 'Filtrar', 'icon' => 'search', 'variant' => 'outline', 'type' => 'submit']) ?>
            <?php if ($temFiltro) { ?>
                <?= component('button', ['label' => 'Limpar', 'icon' => 'x', 'variant' => 'ghost', 'href' => site_url('checklists/modelos')]) ?>
            <?php } ?>
        </div>
    </form>

    <?= component('data-table', ['columns' => $colunas, 'rows' => $results, 'empty' => $vazio, 'caption' => 'Modelos de checklist']) ?>

    <?= component('pagination', $paginacao) ?>
</div>

<form id="form-excluir-modelo" method="post" action="<?= e(site_url('checklists/excluirModelo')) ?>" hidden>
    <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">
    <input type="hidden" name="id" value="" data-modal-de="excluir-modelo" data-modal-valor="id">
</form>
<?= component('modal-confirm', [
    'id' => 'excluir-modelo',
    'title' => 'Excluir modelo?',
    'message' => [
        new HtmlSeguro('<strong class="font-semibold text-text" data-modal-valor="nome"></strong>'),
        ' e as perguntas dele serão removidos. Como nunca foi usado em uma OS, nenhum histórico é afetado. Essa ação não pode ser desfeita.',
    ],
    'confirm_label' => 'Excluir',
    'confirm_attrs' => ['form' => 'form-excluir-modelo'],
]) ?>
