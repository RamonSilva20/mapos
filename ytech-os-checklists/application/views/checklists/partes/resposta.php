<?php
/**
 * Campo de resposta de uma pergunta do checklist, no tipo do snapshot.
 * Usado por checklists/preencher.
 *
 * @var array<string, mixed>     $item        pergunta do snapshot (id, nome, tipo, opcoes, obrigatorio)
 * @var string|list<string>      $valor       resposta atual (lista na seleção múltipla)
 * @var string                   $observacao
 * @var bool                      $observacaoCliente  a observação vai para a via do cliente (interna por padrão)
 * @var string|null              $erro
 * @var list<object>              $fotos       fotos desta pergunta (os_checklist_anexos)
 * @var int                       $restantes   quantas fotos ainda cabem nesta pergunta
 */
$id = (int) $item['id'];
$nome = 'resp[' . $id . ']';
$descricao = $item['nome'];
$tipo = (string) $item['tipo'];
?>
<fieldset class="flex flex-col gap-2 rounded-lg border bg-surface p-3 <?= e($erro !== null ? 'border-danger' : 'border-border') ?>">
    <legend class="px-1 text-label-md text-text">
        <?= e($descricao) ?><?php if (! empty($item['obrigatorio'])) { ?> <span class="text-danger-ink" aria-hidden="true">*</span><span class="sr-only">(obrigatória)</span><?php } ?>
    </legend>

    <?php if ($tipo === 'conformidade' || $tipo === 'boolean') { ?>
        <?php $opcoes = $tipo === 'conformidade' ? CHECKLIST_CONFORMIDADE : ['sim' => 'Sim', 'nao' => 'Não']; ?>
        <div class="flex flex-wrap gap-x-6 gap-y-2">
            <?php foreach ($opcoes as $chave => $rotulo) { ?>
                <?= component('radio', ['name' => $nome, 'value' => (string) $chave, 'label' => $rotulo, 'checked' => $valor === (string) $chave]) ?>
            <?php } ?>
        </div>
    <?php } elseif ($tipo === 'texto') { ?>
        <?= component('textarea', ['name' => $nome, 'label' => $descricao, 'hide_label' => true, 'rows' => 2, 'value' => is_string($valor) && $valor !== '' ? $valor : null, 'attrs' => ['maxlength' => CHECKLIST_LIMITES['texto']]]) ?>
    <?php } elseif ($tipo === 'numero') { ?>
        <?= component('input', ['name' => $nome, 'label' => $descricao, 'hide_label' => true, 'value' => is_string($valor) && $valor !== '' ? $valor : null, 'attrs' => ['inputmode' => 'decimal', 'maxlength' => 20, 'autocomplete' => 'off']]) ?>
    <?php } elseif ($tipo === 'selecao_unica') { ?>
        <?= component('select', ['name' => $nome, 'label' => $descricao, 'hide_label' => true, 'placeholder' => 'Selecione', 'options' => array_combine($item['opcoes'], $item['opcoes']), 'selected' => is_string($valor) && $valor !== '' ? $valor : null]) ?>
    <?php } elseif ($tipo === 'selecao_multipla') { ?>
        <?php $marcadas = checklistMarcadas($valor); ?>
        <div class="flex flex-wrap gap-x-6 gap-y-2">
            <?php foreach ($item['opcoes'] as $n => $opcao) { ?>
                <?= component('checkbox', ['id' => 'resp-' . $id . '-' . $n, 'name' => $nome . '[]', 'value' => $opcao, 'label' => $opcao, 'checked' => in_array($opcao, $marcadas, true)]) ?>
            <?php } ?>
        </div>
    <?php } ?>

    <details class="text-body-md"<?php if ($observacao !== '' || $erro !== null) { ?> open<?php } ?>>
        <summary class="cursor-pointer text-caption text-muted">Observação</summary>
        <div class="mt-2">
            <?= component('textarea', ['name' => 'obs[' . $id . ']', 'label' => 'Observação sobre: ' . $descricao, 'hide_label' => true, 'rows' => 2, 'value' => $observacao !== '' ? $observacao : null, 'attrs' => ['maxlength' => CHECKLIST_LIMITES['observacao']]]) ?>
            <?php if (! empty($item['visivelCliente'])) { ?>
                <div class="mt-1">
                    <?= component('checkbox', ['id' => 'obs-cliente-' . $id, 'name' => 'obsCliente[' . $id . ']', 'value' => '1', 'label' => 'Mostrar esta observação na via do cliente', 'checked' => $observacaoCliente]) ?>
                </div>
            <?php } else { ?>
                <p class="mt-1 text-caption text-muted">Pergunta interna: a observação não sai na via do cliente.</p>
            <?php } ?>
        </div>
    </details>

    <?php if (! empty($item['permiteFoto'])) { ?>
        <div data-fotos data-fotos-item="<?= e((string) $id) ?>">
            <?php $this->load->view('checklists/partes/fotos', ['fotos' => $fotos, 'editavel' => true, 'restantes' => $restantes]); ?>
        </div>
    <?php } ?>

    <?php if ($erro !== null) { ?>
        <p class="text-caption text-danger-ink" role="alert"><?= e($erro) ?></p>
    <?php } ?>
</fieldset>
