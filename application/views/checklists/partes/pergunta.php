<?php
/**
 * Uma pergunta do formulário do modelo (checklists/formulario_modelo). $i é o
 * índice dos nomes itens[$i][...] e, no <template>, o marcador __I__ que o
 * módulo checklists/modelo troca ao adicionar uma pergunta.
 *
 * @var string|int             $i
 * @var array<string, mixed>   $item  id, nome, tipo, opcoes, grupo, obrigatorio, visivelCliente, permiteFoto, ordem
 * @var array<string, string>  $err   erros da pergunta, por campo
 */
$i = (string) $i;
$selecao = in_array($item['tipo'], ['selecao_unica', 'selecao_multipla'], true);
?>
<fieldset class="flex flex-col gap-3 rounded-lg border border-border bg-surface-subtle p-3" data-modelo-linha>
    <legend class="sr-only">Pergunta</legend>
    <?php if ($item['id'] !== null) { ?>
        <input type="hidden" name="itens[<?= e($i) ?>][id]" value="<?= e((string) (int) $item['id']) ?>">
    <?php } ?>
    <div class="grid gap-3 sm:grid-cols-[5rem_minmax(0,1fr)_minmax(0,16rem)]">
        <?= component('input', [
            'id' => 'item-' . $i . '-ordem',
            'name' => 'itens[' . $i . '][ordem]',
            'label' => 'Ordem',
            'type' => 'number',
            'value' => $item['ordem'] === '' ? null : (string) $item['ordem'],
            'attrs' => ['min' => 1, 'max' => 999, 'inputmode' => 'numeric'],
        ]) ?>
        <?= component('input', [
            'id' => 'item-' . $i . '-nome',
            'name' => 'itens[' . $i . '][nome]',
            'label' => 'Pergunta',
            'value' => $item['nome'] !== '' ? $item['nome'] : null,
            'error' => $err['nome'] ?? null,
            'attrs' => ['maxlength' => 255, 'data-msg-vazio' => 'Escreva a pergunta.'],
        ]) ?>
        <?= component('select', [
            'id' => 'item-' . $i . '-tipo',
            'name' => 'itens[' . $i . '][tipo]',
            'label' => 'Tipo de resposta',
            'options' => CHECKLIST_TIPOS,
            'selected' => $item['tipo'],
            'error' => $err['tipo'] ?? null,
            'attrs' => ['data-modelo-tipo' => true],
        ]) ?>
    </div>
    <div class="grid gap-3 sm:grid-cols-2">
        <?= component('input', [
            'id' => 'item-' . $i . '-grupo',
            'name' => 'itens[' . $i . '][grupo]',
            'label' => 'Seção (opcional)',
            'help' => 'Agrupa perguntas na tela e na impressão. Ex.: Tela, Bateria.',
            'value' => $item['grupo'] !== '' ? $item['grupo'] : null,
            'error' => $err['grupo'] ?? null,
            'attrs' => ['maxlength' => 100],
        ]) ?>
        <div data-modelo-opcoes<?php if (! $selecao) { ?> hidden<?php } ?>>
            <?= component('textarea', [
                'id' => 'item-' . $i . '-opcoes',
                'name' => 'itens[' . $i . '][opcoes]',
                'label' => 'Opções (uma por linha)',
                'rows' => 3,
                'value' => $item['opcoes'] !== '' ? $item['opcoes'] : null,
                'error' => $err['opcoes'] ?? null,
            ]) ?>
        </div>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-x-6 gap-y-2">
            <?= component('checkbox', ['id' => 'item-' . $i . '-obrigatorio', 'name' => 'itens[' . $i . '][obrigatorio]', 'label' => 'Obrigatória', 'checked' => (bool) $item['obrigatorio']]) ?>
            <?= component('checkbox', ['id' => 'item-' . $i . '-foto', 'name' => 'itens[' . $i . '][permiteFoto]', 'label' => 'Aceita fotos', 'checked' => (bool) ($item['permiteFoto'] ?? false)]) ?>
            <input type="hidden" name="itens[<?= e($i) ?>][visivelCliente]" value="0">
            <?= component('checkbox', ['id' => 'item-' . $i . '-visivel', 'name' => 'itens[' . $i . '][visivelCliente]', 'label' => 'Aparece na via do cliente', 'checked' => (bool) $item['visivelCliente']]) ?>
        </div>
        <?= component('button', ['label' => 'Remover pergunta', 'icon' => 'trash-2', 'variant' => 'ghost', 'size' => 'sm', 'class' => 'hover:text-danger-ink', 'attrs' => ['data-modelo-remover' => true]]) ?>
    </div>
</fieldset>
