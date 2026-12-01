<?php
/**
 * Formulário de status da OS, para cadastrar e editar, no padrão dos
 * formulários (#2851). A etapa fica travada quando há OS no status: ela
 * decide as regras dessas OS.
 *
 * @var object|null           $status        null ao cadastrar
 * @var int                   $os_no_status
 * @var array{nome: string, etapa: string, cor: string, listar: bool, ativo: bool} $valores
 * @var array<string, string> $erros         por campo; _geral para falha ao salvar
 */
$editando = $status !== null;
$etapaTravada = $editando && $os_no_status > 0;
$erroGeral = $erros['_geral'] ?? null;
$errosDeCampo = array_diff_key($erros, ['_geral' => true]);
$etapa = $etapaTravada ? $status->etapa : $valores['etapa'];
?>
<div class="flex max-w-2xl flex-col gap-4 pt-2 pb-8">
    <header>
        <h1 class="font-display text-heading-xl text-text"><?= e($editando ? 'Editar status' : 'Novo status') ?></h1>
        <p class="text-caption text-muted"><?= e($editando ? $status->nome : 'Um status da OS, com a etapa que decide o que ele faz.') ?></p>
    </header>

    <?php if ($erroGeral !== null) { ?>
        <?= component('alert', ['variant' => 'danger', 'message' => $erroGeral]) ?>
    <?php } elseif ($errosDeCampo !== []) { ?>
        <?= component('alert', ['variant' => 'danger', 'message' => count($errosDeCampo) === 1 ? 'Confira o campo destacado.' : 'Confira os ' . count($errosDeCampo) . ' campos destacados.']) ?>
    <?php } ?>

    <form method="post" action="<?= e(current_url()) ?>" novalidate class="flex flex-col gap-4" <?= js_module('formulario/padrao') ?>>
        <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">

        <section class="grid gap-4 rounded-xl border border-border bg-surface p-4 sm:grid-cols-2 sm:p-6" aria-label="Dados do status">
            <div class="sm:col-span-2">
                <?= component('input', [
                    'name' => 'nome',
                    'label' => 'Nome',
                    'required' => true,
                    'value' => $valores['nome'] !== '' ? $valores['nome'] : null,
                    'help' => 'Como aparece na OS, nos filtros e para o cliente. Até 45 caracteres.',
                    'error' => $errosDeCampo['nome'] ?? null,
                    'attrs' => ['maxlength' => 45, 'autofocus' => ! $editando, 'data-msg-vazio' => 'Informe o nome do status.'],
                ]) ?>
            </div>
            <?= component('select', [
                'name' => 'etapa',
                'label' => 'Etapa',
                'options' => OS_ETAPAS,
                'selected' => $etapa,
                'required' => true,
                'disabled' => $etapaTravada,
                'help' => $etapaTravada
                    ? ($os_no_status === 1 ? 'Uma OS está' : $os_no_status . ' OS estão') . ' neste status, então a etapa não muda. Para isso, crie um status na outra etapa e passe as OS para ele.'
                    : (OS_ETAPAS_AJUDA[$etapa] ?? null),
                'error' => $errosDeCampo['etapa'] ?? null,
            ]) ?>
            <?= component('select', [
                'name' => 'cor',
                'label' => 'Cor',
                'options' => OS_STATUS_CORES_ROTULOS,
                'selected' => $valores['cor'],
                'required' => true,
                'error' => $errosDeCampo['cor'] ?? null,
            ]) ?>
            <div class="flex flex-wrap gap-2 sm:col-span-2" aria-label="Cores disponíveis">
                <?php foreach (OS_STATUS_CORES_ROTULOS as $cor => $rotulo) { ?>
                    <?= component('pill-status', ['label' => $rotulo, 'variant' => $cor]) ?>
                <?php } ?>
            </div>
            <div class="flex flex-col gap-3 sm:col-span-2">
                <?= component('checkbox', [
                    'name' => 'listar',
                    'label' => 'Mostrar na listagem de OS sem filtro',
                    'checked' => $valores['listar'],
                    'help' => 'Desmarcado, as OS deste status só aparecem ao filtrar por ele.',
                ]) ?>
                <?= component('checkbox', [
                    'name' => 'ativo',
                    'label' => 'Ativo',
                    'checked' => $valores['ativo'],
                    'help' => 'Inativo, o status sai da escolha na OS, mas as OS que estão nele continuam com ele.',
                    'error' => $errosDeCampo['ativo'] ?? null,
                ]) ?>
            </div>
        </section>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <?= component('button', ['label' => 'Cancelar', 'variant' => 'ghost', 'href' => site_url('os_status')]) ?>
            <?= component('button', ['label' => $editando ? 'Salvar alterações' : 'Cadastrar status', 'icon' => 'save', 'type' => 'submit', 'attrs' => ['data-rotulo-carregando' => 'Salvando…']]) ?>
        </div>
    </form>
</div>
