<?php
/**
 * Preenchimento do checklist de uma OS. Usa sempre o snapshot gravado ao
 * iniciar: as perguntas são as da época, mesmo que o modelo tenha mudado.
 *
 * "Salvar rascunho" grava o que foi respondido e deixa continuar depois;
 * "Concluir" exige as perguntas obrigatórias e fecha o checklist.
 * Esta tela não usa formulario/padrao: o módulo põe o botão em carregamento
 * ao enviar, e o botão clicado precisa ir junto no POST (name="acao").
 *
 * @var object                       $preenchimento
 * @var array<string, mixed>         $snapshot
 * @var array<int, array<string, mixed>> $respostas   por idItem: resposta e observacao
 * @var string                       $observacoesGerais
 * @var array<string, string>        $erros
 * @var array<int, string>           $errosItens
 * @var array<int|string, list<object>> $fotosPorLocal  fotos por idItem, ou 'geral'
 */
$itens = $snapshot['itens'];
$grupos = checklistAgruparPorGrupo($itens);
$idOs = (int) $preenchimento->idOs;
$erroGeral = $erros['_geral'] ?? null;
$totalDeErros = count($errosItens) + count(array_diff_key($erros, ['_geral' => true]));
$resumo = checklistResumo($itens, $respostas);
$totalDeFotos = array_sum(array_map('count', $fotosPorLocal));
$restantesNoTotal = max(0, CHECKLIST_LIMITES['fotosTotal'] - $totalDeFotos);
$restantesEm = static fn (array $aqui) => min(CHECKLIST_LIMITES['fotosPorLocal'] - count($aqui), $restantesNoTotal);
$fotosGerais = $fotosPorLocal['geral'] ?? [];
?>
<div class="flex max-w-4xl flex-col gap-4 pt-2 pb-8" <?= js_module('checklists/fotos') ?>
    data-checklist="<?= e((string) (int) $preenchimento->idOsChecklist) ?>"
    data-url-enviar="<?= e(site_url('checklists/enviarFoto')) ?>"
    data-url-excluir="<?= e(site_url('checklists/excluirFoto')) ?>">
    <header class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h1 class="font-display text-heading-xl text-text"><?= e((string) ($preenchimento->modeloNome ?? $snapshot['modelo']['nome'] ?? '')) ?></h1>
            <p class="text-caption text-muted">
                <?= e('Checklist de ' . checklistEtapaRotulo((string) $preenchimento->etapa) . ' · OS #' . str_pad((string) $idOs, 4, '0', STR_PAD_LEFT) . ' · iniciado por ' . ($preenchimento->tecnicoNome ?? '—')) ?>
            </p>
        </div>
        <?= component('pill-status', ['label' => 'Rascunho', 'variant' => 'warning']) ?>
    </header>

    <?php if ($erroGeral !== null) { ?>
        <?= component('alert', ['variant' => 'danger', 'message' => $erroGeral]) ?>
    <?php } elseif ($totalDeErros > 0) { ?>
        <?= component('alert', ['variant' => 'danger', 'message' => $totalDeErros === 1 ? 'Confira a pergunta destacada.' : 'Confira as ' . $totalDeErros . ' perguntas destacadas.']) ?>
    <?php } ?>

    <p class="text-caption text-muted" aria-live="polite">
        <?= e($resumo['respondidas'] . ' de ' . $resumo['total'] . ' perguntas respondidas' . ($resumo['obrigatoriasPendentes'] > 0 ? ' · ' . $resumo['obrigatoriasPendentes'] . ' obrigatória(s) pendente(s)' : '')) ?>
    </p>

    <form method="post" action="<?= e(current_url()) ?>" novalidate class="flex flex-col gap-4">
        <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">

        <?php foreach ($grupos as $nomeDoGrupo => $itensDoGrupo) { ?>
            <section class="flex flex-col gap-3 rounded-xl border border-border bg-surface-subtle p-4">
                <?php if ($nomeDoGrupo !== '') { ?>
                    <h2 class="text-heading-sm text-text"><?= e($nomeDoGrupo) ?></h2>
                <?php } ?>
                <?php foreach ($itensDoGrupo as $item) { ?>
                    <?php $this->load->view('checklists/partes/resposta', [
                        'item' => $item,
                        'valor' => $respostas[(int) $item['id']]['resposta'] ?? '',
                        'observacao' => (string) ($respostas[(int) $item['id']]['observacao'] ?? ''),
                        'observacaoCliente' => ! empty($respostas[(int) $item['id']]['observacaoCliente']),
                        'erro' => $errosItens[(int) $item['id']] ?? null,
                        'fotos' => $fotosPorLocal[(int) $item['id']] ?? [],
                        'restantes' => $restantesEm($fotosPorLocal[(int) $item['id']] ?? []),
                    ]); ?>
                <?php } ?>
            </section>
        <?php } ?>

        <section class="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4" aria-labelledby="fotos-gerais">
            <h2 id="fotos-gerais" class="text-heading-sm text-text">Fotos do equipamento</h2>
            <p class="text-caption text-muted">Fotos gerais do checklist. Ficam só na via interna.</p>
            <div data-fotos data-fotos-item="">
                <?php $this->load->view('checklists/partes/fotos', ['fotos' => $fotosGerais, 'editavel' => true, 'restantes' => $restantesEm($fotosGerais)]); ?>
            </div>
        </section>

        <section class="rounded-xl border border-border bg-surface p-4">
            <?= component('textarea', [
                'name' => 'observacoes',
                'label' => 'Observações gerais (internas)',
                'rows' => 3,
                'value' => $observacoesGerais !== '' ? $observacoesGerais : null,
                'error' => $erros['observacoes'] ?? null,
                'help' => 'Não saem na via do cliente.',
                'attrs' => ['maxlength' => CHECKLIST_LIMITES['texto']],
            ]) ?>
        </section>

        <div class="flex flex-wrap gap-2">
            <?= component('button', ['label' => 'Concluir checklist', 'icon' => 'circle-check', 'type' => 'submit', 'name' => 'acao', 'value' => 'concluir']) ?>
            <?= component('button', ['label' => 'Salvar rascunho', 'icon' => 'save', 'variant' => 'outline', 'type' => 'submit', 'name' => 'acao', 'value' => 'salvar']) ?>
            <?= component('button', ['label' => 'Voltar à OS', 'variant' => 'ghost', 'href' => site_url('checklists/daOs/' . $idOs)]) ?>
        </div>
    </form>
</div>
