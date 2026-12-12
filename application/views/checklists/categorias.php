<?php
/**
 * Categorias de equipamento dos checklists (Notebook, Desktop, ...). O
 * administrador cria novas e desativa as que não usa mais; desativar não
 * mexe nos modelos que já usam a categoria.
 *
 * @var list<object> $categorias
 * @var string|null  $erro
 * @var string       $nomeDigitado
 */
$token = $this->security->get_csrf_token_name();
$hash = $this->security->get_csrf_hash();
?>
<div class="flex max-w-3xl flex-col gap-4 pt-2 pb-8">
    <header class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="font-display text-heading-xl text-text">Categorias de checklist</h1>
            <p class="text-caption text-muted">Tipos de equipamento usados para organizar os modelos.</p>
        </div>
        <?= component('button', ['label' => 'Modelos', 'icon' => 'file-text', 'variant' => 'outline', 'href' => site_url('checklists/modelos')]) ?>
    </header>

    <form method="post" action="<?= e(site_url('checklists/categorias')) ?>" novalidate class="grid items-start gap-3 rounded-xl border border-border bg-surface p-4 sm:grid-cols-[minmax(0,1fr)_auto]" <?= js_module('formulario/padrao') ?>>
        <input type="hidden" name="<?= e($token) ?>" value="<?= e($hash) ?>">
        <?= component('input', [
            'name' => 'nome',
            'label' => 'Nova categoria',
            'required' => true,
            'value' => $nomeDigitado !== '' ? $nomeDigitado : null,
            'error' => $erro,
            'placeholder' => 'Ex.: Tablet',
            'attrs' => ['maxlength' => 100, 'data-msg-vazio' => 'Informe o nome da categoria.'],
        ]) ?>
        <?= component('button', ['label' => 'Adicionar', 'icon' => 'plus', 'type' => 'submit', 'class' => 'sm:mt-7']) ?>
    </form>

    <?php if ($categorias === []) { ?>
        <?= component('empty-state', ['title' => 'Nenhuma categoria', 'message' => 'Adicione a primeira categoria acima.', 'icon' => 'copy']) ?>
    <?php } else { ?>
        <ul class="divide-y divide-border rounded-xl border border-border bg-surface" aria-label="Categorias cadastradas">
            <?php foreach ($categorias as $categoria) { ?>
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <span class="flex items-center gap-3">
                        <span class="text-label-md text-text"><?= e($categoria->nome) ?></span>
                        <?= component('pill-status', (int) $categoria->ativo === 1 ? ['label' => 'Ativa', 'variant' => 'success'] : ['label' => 'Inativa', 'variant' => 'neutral']) ?>
                    </span>
                    <form method="post" action="<?= e(site_url('checklists/alternarCategoria')) ?>">
                        <input type="hidden" name="<?= e($token) ?>" value="<?= e($hash) ?>">
                        <input type="hidden" name="id" value="<?= e((string) (int) $categoria->idCategoria) ?>">
                        <?= component('button', ['label' => (int) $categoria->ativo === 1 ? 'Desativar ' . $categoria->nome : 'Ativar ' . $categoria->nome, 'variant' => 'outline', 'size' => 'sm', 'type' => 'submit']) ?>
                    </form>
                </li>
            <?php } ?>
        </ul>
    <?php } ?>
</div>
