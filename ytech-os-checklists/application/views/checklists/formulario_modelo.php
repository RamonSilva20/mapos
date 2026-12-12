<?php
/**
 * Formulário do modelo de checklist (Ytech-OS): o administrador monta o
 * modelo e as perguntas sem programação. Segue clientes/formulario.php:
 * POST comum com CSRF, validação no navegador (formulario/padrao) e de novo
 * no servidor, erro em cada campo, um único button-primary.
 *
 * As perguntas são linhas repetidas. O módulo checklists/modelo adiciona e
 * remove linhas a partir do <template> e mostra o campo de opções só para os
 * tipos de seleção. A ordem é o número do campo "Ordem" de cada linha.
 *
 * @var object|null                $modelo      null ao criar
 * @var array<string, mixed>       $valores     nomeModelo, etapa, categoria, descricao, ativo
 * @var list<array<string, mixed>> $itens       perguntas como a tela as mostra
 * @var array<string, string>      $erros       por campo; _geral para falha ao salvar
 * @var array<int|string, mixed>   $errosItens  por posição da pergunta e campo; _geral do conjunto
 * @var list<object>               $categorias  categorias ativas
 */
$editando = $modelo !== null;
$erroGeral = $erros['_geral'] ?? null;
$errosDeCampo = array_diff_key($erros, ['_geral' => true]);
$erroDosItens = is_string($errosItens['_geral'] ?? null) ? $errosItens['_geral'] : null;
$errosPorLinha = array_filter($errosItens, 'is_array');
$totalDeErros = count($errosDeCampo) + count($errosPorLinha) + ($erroDosItens !== null ? 1 : 0);

$caixa = 'rounded-xl border border-border bg-surface p-4 sm:p-6';
$grade = 'mt-4 grid gap-4 sm:grid-cols-2';

$opcoesCategoria = [];
foreach ($categorias as $categoria) {
    $opcoesCategoria[(string) $categoria->nome] = (string) $categoria->nome;
}
// A categoria do modelo continua aparecendo mesmo se foi desativada depois.
if (($valores['categoria'] ?? '') !== '' && ! isset($opcoesCategoria[$valores['categoria']])) {
    $opcoesCategoria[$valores['categoria']] = $valores['categoria'];
}

$linhaVazia = ['id' => null, 'posicao' => -1, 'nome' => '', 'tipo' => 'conformidade', 'opcoes' => '', 'grupo' => '', 'obrigatorio' => false, 'visivelCliente' => true, 'permiteFoto' => false, 'ordem' => ''];
if ($itens === []) {
    $itens = [['posicao' => 0] + $linhaVazia];
}
?>
<div class="flex max-w-5xl flex-col gap-4 pt-2 pb-8" <?= js_module('checklists/modelo') ?>>
    <header>
        <h1 class="font-display text-heading-xl text-text"><?= e($editando ? 'Editar modelo' : 'Novo modelo de checklist') ?></h1>
        <p class="text-caption text-muted"><?= e($editando ? $modelo->nomeModelo . ' · versão ' . (int) $modelo->versao : 'Defina as perguntas que o técnico vai responder na OS.') ?></p>
    </header>

    <?php if ($editando) { ?>
        <?= component('alert', ['variant' => 'info', 'message' => 'Alterações valem só para os próximos checklists. Os que já foram iniciados guardam as perguntas da época e não mudam.']) ?>
    <?php } ?>

    <?php if ($erroGeral !== null) { ?>
        <?= component('alert', ['variant' => 'danger', 'message' => $erroGeral]) ?>
    <?php } elseif ($totalDeErros > 0) { ?>
        <?= component('alert', ['variant' => 'danger', 'message' => $erroDosItens ?? ($totalDeErros === 1 ? 'Confira o campo destacado.' : 'Confira os campos destacados.')]) ?>
    <?php } ?>

    <form method="post" action="<?= e(current_url()) ?>" novalidate class="flex flex-col gap-4" <?= js_module('formulario/padrao') ?>>
        <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">

        <section class="<?= e($caixa) ?>" aria-labelledby="secao-modelo">
            <h2 id="secao-modelo" class="text-heading-sm text-text">Modelo</h2>
            <div class="<?= e($grade) ?>">
                <div class="sm:col-span-2">
                    <?= component('input', [
                        'name' => 'nomeModelo',
                        'label' => 'Nome do modelo',
                        'required' => true,
                        'value' => $valores['nomeModelo'] !== '' ? $valores['nomeModelo'] : null,
                        'error' => $errosDeCampo['nomeModelo'] ?? null,
                        'attrs' => ['maxlength' => 255, 'autofocus' => ! $editando, 'data-msg-vazio' => 'Informe o nome do modelo.'],
                    ]) ?>
                </div>
                <?= component('select', [
                    'name' => 'etapa',
                    'label' => 'Etapa',
                    'options' => CHECKLIST_ETAPAS_DO_MODELO,
                    'selected' => $valores['etapa'],
                    'error' => $errosDeCampo['etapa'] ?? null,
                    'help' => 'Em qual etapa da OS este modelo pode ser usado.',
                ]) ?>
                <?= component('select', [
                    'name' => 'categoria',
                    'label' => 'Categoria do equipamento',
                    'placeholder' => 'Qualquer equipamento',
                    'options' => $opcoesCategoria,
                    'selected' => $valores['categoria'] !== '' ? $valores['categoria'] : null,
                    'error' => $errosDeCampo['categoria'] ?? null,
                    'help' => 'Novas categorias são criadas em Categorias.',
                ]) ?>
                <div class="sm:col-span-2">
                    <?= component('textarea', [
                        'name' => 'descricao',
                        'label' => 'Descrição (opcional)',
                        'rows' => 2,
                        'value' => $valores['descricao'] !== '' ? $valores['descricao'] : null,
                        'error' => $errosDeCampo['descricao'] ?? null,
                    ]) ?>
                </div>
                <div class="sm:col-span-2">
                    <?= component('switch', ['name' => 'ativo', 'label' => 'Modelo ativo', 'checked' => (bool) $valores['ativo'], 'help' => 'Modelo inativo não aparece para novos checklists.']) ?>
                </div>
            </div>
        </section>

        <section class="<?= e($caixa) ?>" aria-labelledby="secao-perguntas">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 id="secao-perguntas" class="text-heading-sm text-text">Perguntas</h2>
                    <p class="mt-0.5 text-caption text-muted">A ordem segue o número de cada pergunta.</p>
                </div>
                <?= component('button', ['label' => 'Adicionar pergunta', 'icon' => 'plus', 'variant' => 'outline', 'attrs' => ['data-modelo-adicionar' => true]]) ?>
            </div>
            <?php if ($erroDosItens !== null) { ?>
                <p class="mt-3 text-caption text-danger-ink" role="alert"><?= e($erroDosItens) ?></p>
            <?php } ?>
            <div class="mt-4 flex flex-col gap-3" data-modelo-linhas>
                <?php foreach (array_values($itens) as $n => $item) { ?>
                    <?php $this->load->view('checklists/partes/pergunta', ['i' => $n, 'item' => $item, 'err' => is_array($errosItens[$item['posicao']] ?? null) ? $errosItens[$item['posicao']] : []]); ?>
                <?php } ?>
            </div>
            <template data-modelo-modelo>
                <?php $this->load->view('checklists/partes/pergunta', ['i' => '__I__', 'item' => $linhaVazia, 'err' => []]); ?>
            </template>
        </section>

        <div class="flex flex-wrap gap-2">
            <?= component('button', ['label' => 'Salvar modelo', 'icon' => 'save', 'type' => 'submit']) ?>
            <?= component('button', ['label' => 'Cancelar', 'variant' => 'ghost', 'href' => site_url('checklists/modelos')]) ?>
        </div>
    </form>
</div>
