<?php
/**
 * Configurações > Status da OS: as regras (status de uma OS nova e do
 * Faturar) e a lista na ordem dos selects, filtros e painel. Subir e descer
 * enviam o formulário oculto form-mover-status; excluir passa pelo
 * modal-confirm. "Novo status" vem pela topbar.
 *
 * @var list<object>          $results       linhas de os_status com total_os
 * @var string                $inicial       id escolhido para uma OS nova
 * @var string                $faturar       id escolhido para o Faturar
 * @var array<string, string> $erros_regras
 * @var array<int, list<string>> $papeis     id => ["OS nova", "Faturar"]
 */
$ultimo = count($results) - 1;
$erroGeral = $erros_regras['_geral'] ?? null;

$colunas = [
    ['label' => 'Ordem', 'nowrap' => true, 'render' => function ($s) use ($results, $ultimo) {
        $posicao = array_search($s, $results, true);

        return [
            component('button', ['label' => 'Subir ' . $s->nome, 'icon' => 'arrow-up', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'type' => 'submit', 'disabled' => $posicao === 0, 'name' => 'alvo', 'value' => $s->id . ':subir', 'attrs' => ['form' => 'form-mover-status']]),
            component('button', ['label' => 'Descer ' . $s->nome, 'icon' => 'arrow-down', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'type' => 'submit', 'disabled' => $posicao === $ultimo, 'name' => 'alvo', 'value' => $s->id . ':descer', 'attrs' => ['form' => 'form-mover-status']]),
        ];
    }],
    ['label' => 'Status', 'class' => 'min-w-40', 'render' => fn ($s) => [
        component('pill-status', ['label' => $s->nome, 'variant' => in_array($s->cor, OS_STATUS_CORES, true) ? $s->cor : 'neutral']),
        isset($papeis[(int) $s->id]) ? new HtmlSeguro('<span class="ml-2 text-caption text-muted">' . e('Usado em: ' . implode(' e ', $papeis[(int) $s->id])) . '</span>') : null,
    ]],
    ['label' => 'Etapa', 'nowrap' => true, 'render' => fn ($s) => OS_ETAPAS[$s->etapa] ?? $s->etapa],
    ['label' => 'Na listagem', 'nowrap' => true, 'hide_until' => 'md', 'render' => fn ($s) => (int) $s->listar === 1 ? 'Sim' : 'Não'],
    ['label' => 'Situação', 'nowrap' => true, 'render' => fn ($s) => component('pill-status', (int) $s->ativo === 1 ? ['label' => 'Ativo', 'variant' => 'success'] : ['label' => 'Inativo', 'variant' => 'neutral'])],
    ['label' => 'OS', 'align' => 'right', 'nowrap' => true, 'render' => fn ($s) => number_format((int) $s->total_os, 0, ',', '.')],
    ['label' => 'Ações', 'align' => 'right', 'nowrap' => true, 'render' => fn ($s) => [
        component('button', ['label' => 'Editar ' . $s->nome, 'icon' => 'pencil', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'href' => site_url('os_status/editar/' . $s->id)]),
        component('button', ['label' => 'Excluir ' . $s->nome, 'icon' => 'trash-2', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'class' => 'hover:text-danger-ink', 'attrs' => [
            'data-modal-abrir' => 'excluir-status',
            'data-valor-id' => (string) $s->id,
            'data-valor-nome' => $s->nome,
        ]]),
    ]],
];
?>
<div class="flex flex-col gap-4 pt-2 pb-8">
    <header>
        <h1 class="font-display text-heading-xl text-text">Status da OS</h1>
        <p class="text-caption text-muted">A ordem vale para a escolha do status, os filtros e o painel. O que cada status faz vem da etapa dele.</p>
    </header>

    <form method="post" action="<?= e(site_url('os_status/regras')) ?>" novalidate class="flex flex-col gap-4 rounded-xl border border-border bg-surface p-4 sm:p-6" aria-labelledby="titulo-regras" <?= js_module('formulario/padrao') ?>>
        <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">
        <h2 id="titulo-regras" class="text-heading-sm text-text">Regras</h2>
        <?php if ($erroGeral !== null) { ?>
            <?= component('alert', ['variant' => 'danger', 'message' => $erroGeral]) ?>
        <?php } ?>
        <div class="grid gap-4 md:grid-cols-2">
            <?= component('select', [
                'name' => 'os_status_inicial',
                'label' => 'Status de uma OS nova',
                'options' => osStatusOpcoesDaRegra(OS_STATUS_INICIAL_RECUSADAS),
                'selected' => $inicial,
                'required' => true,
                'help' => 'Usado quando a OS é aberta sem escolher o status (painel, área do cliente, aplicativo).',
                'error' => $erros_regras['os_status_inicial'] ?? null,
            ]) ?>
            <?= component('select', [
                'name' => 'os_status_faturar',
                'label' => 'Status ao faturar',
                'options' => osStatusOpcoesDaRegra(OS_STATUS_FATURAR_RECUSADAS),
                'selected' => $faturar,
                'required' => true,
                'help' => 'Para onde a OS vai no Faturar. Fora da etapa faturada, a OS ganha a marca "Faturada" ao lado do status.',
                'error' => $erros_regras['os_status_faturar'] ?? null,
            ]) ?>
        </div>
        <div>
            <?= component('button', ['label' => 'Salvar regras', 'icon' => 'save', 'variant' => 'outline', 'type' => 'submit', 'attrs' => ['data-rotulo-carregando' => 'Salvando…']]) ?>
        </div>
    </form>

    <?= component('data-table', [
        'columns' => $colunas,
        'rows' => $results,
        'empty' => 'Nenhum status cadastrado.',
        'caption' => 'Status da OS',
    ]) ?>

    <section class="rounded-xl border border-border bg-surface p-4 sm:p-6" aria-labelledby="titulo-etapas">
        <h2 id="titulo-etapas" class="text-heading-sm text-text">O que cada etapa faz</h2>
        <dl class="mt-3 grid gap-3 md:grid-cols-2">
            <?php foreach (OS_ETAPAS_AJUDA as $etapa => $ajuda) { ?>
                <div>
                    <dt class="text-label-md text-text"><?= e(OS_ETAPAS[$etapa]) ?></dt>
                    <dd class="text-body-md text-muted"><?= e($ajuda) ?></dd>
                </div>
            <?php } ?>
        </dl>
    </section>
</div>

<form id="form-mover-status" method="post" action="<?= e(site_url('os_status/mover')) ?>" hidden>
    <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">
</form>
<form id="form-excluir-status" method="post" action="<?= e(site_url('os_status/excluir')) ?>" hidden>
    <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">
    <input type="hidden" name="id" value="" data-modal-de="excluir-status" data-modal-valor="id">
</form>
<?= component('modal-confirm', [
    'id' => 'excluir-status',
    'title' => 'Excluir status?',
    // O nome entra pelo modal.js (textContent); aqui só o marcador vazio.
    'message' => [
        new HtmlSeguro('<strong class="font-semibold text-text" data-modal-valor="nome"></strong>'),
        ' sai da lista. Só dá para excluir um status sem OS e sem histórico; os outros podem ser desativados. Essa ação não pode ser desfeita.',
    ],
    'confirm_label' => 'Excluir',
    'confirm_attrs' => ['form' => 'form-excluir-status'],
]) ?>
