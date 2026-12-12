<?php
/**
 * Consulta de um checklist, com as perguntas e respostas da época
 * (snapshot), o resumo e as ações de impressão.
 *
 * @var object                            $preenchimento
 * @var array<string, mixed>              $snapshot
 * @var array<int, array<string, mixed>>  $respostas
 * @var array<string, mixed>              $resumo
 * @var array{preencher: bool, excluir: bool} $pode
 * @var array<int|string, list<object>>       $fotosPorLocal  fotos por idItem, ou 'geral'
 */
$idOs = (int) $preenchimento->idOs;
$id = (int) $preenchimento->idOsChecklist;
$concluido = $preenchimento->status === 'concluido';
$quando = static fn (?string $data) => $data ? date('d/m/Y H:i', strtotime($data)) : '';
$grupos = checklistAgruparPorGrupo($snapshot['itens']);
$reconstruido = checklistEhReconstruido($snapshot);
$nomeDoModelo = (string) ($preenchimento->modeloNome ?? $snapshot['modelo']['nome'] ?? '');
$variantes = ['conforme' => 'success', 'nao_conforme' => 'danger', 'nao_testado' => 'warning', 'nao_aplicavel' => 'neutral'];
?>
<div class="flex max-w-4xl flex-col gap-4 pt-2 pb-8">
    <header class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h1 class="font-display text-heading-xl text-text"><?= e($nomeDoModelo) ?></h1>
            <p class="text-caption text-muted">
                <?= e(($reconstruido ? 'Checklist' : 'Checklist de ' . checklistEtapaRotulo((string) $preenchimento->etapa)) . ' · OS #' . str_pad((string) $idOs, 4, '0', STR_PAD_LEFT) . ' · ' . ((int) ($snapshot['modelo']['versao'] ?? 0) > 0 ? 'modelo versão ' . (int) $snapshot['modelo']['versao'] : 'versão do modelo não informada')) ?>
            </p>
        </div>
        <?= component('pill-status', $concluido ? ['label' => 'Concluído', 'variant' => 'success'] : ['label' => 'Rascunho', 'variant' => 'warning']) ?>
    </header>

    <?php if ($reconstruido) { ?>
        <?= component('alert', ['variant' => 'warning', 'message' => 'Registro do sistema antigo. O sistema antigo não guardava as perguntas da época, então elas foram reconstruídas a partir do modelo atual, só com as perguntas que têm resposta, e o texto pode ter mudado desde então. Etapa, versão do modelo e visibilidade para o cliente não foram informadas.']) ?>
    <?php } ?>

    <div class="flex flex-wrap gap-2">
        <?= component('button', ['label' => 'Baixar PDF', 'icon' => 'download', 'href' => site_url('checklists/pdf/' . $id), 'attrs' => ['target' => '_blank', 'rel' => 'noopener']]) ?>
        <?= component('button', ['label' => 'PDF da via do cliente', 'icon' => 'download', 'variant' => 'outline', 'href' => site_url('checklists/pdf/' . $id) . '?via=cliente', 'attrs' => ['target' => '_blank', 'rel' => 'noopener']]) ?>
        <?= component('button', ['label' => 'Imprimir', 'icon' => 'printer', 'variant' => 'outline', 'href' => site_url('checklists/imprimir/' . $id), 'attrs' => ['target' => '_blank', 'rel' => 'noopener']]) ?>
        <?= component('button', ['label' => 'Imprimir via do cliente', 'icon' => 'printer', 'variant' => 'outline', 'href' => site_url('checklists/imprimir/' . $id) . '?via=cliente', 'attrs' => ['target' => '_blank', 'rel' => 'noopener']]) ?>
        <?php if (! $concluido && $pode['preencher']) { ?>
            <?= component('button', ['label' => 'Continuar preenchendo', 'icon' => 'pencil', 'variant' => 'outline', 'href' => site_url('checklists/preencher/' . $id)]) ?>
        <?php } ?>
        <?= component('button', ['label' => 'Checklists da OS', 'variant' => 'ghost', 'href' => site_url('checklists/daOs/' . $idOs)]) ?>
    </div>

    <dl class="grid gap-3 rounded-xl border border-border bg-surface p-4 sm:grid-cols-2 sm:p-6">
        <div><dt class="text-caption text-muted">Iniciado por</dt><dd class="text-body-md text-text"><?= e(($preenchimento->tecnicoNome ?? '—') . ' em ' . $quando($preenchimento->dataPreenchimento)) ?></dd></div>
        <div><dt class="text-caption text-muted"><?= e($reconstruido ? 'Registrado em' : ($concluido ? 'Concluído por' : 'Última alteração')) ?></dt><dd class="text-body-md text-text"><?= e($reconstruido ? $quando($preenchimento->dataPreenchimento) : ($concluido ? ($preenchimento->concluidoPorNome ?? '—') . ' em ' . $quando($preenchimento->dataConclusao) : $quando($preenchimento->dataAtualizacao))) ?></dd></div>
        <div><dt class="text-caption text-muted">Respondidas</dt><dd class="text-body-md text-text"><?= e($resumo['respondidas'] . ' de ' . $resumo['total']) ?></dd></div>
        <div>
            <dt class="text-caption text-muted">Conformidade</dt>
            <dd class="flex flex-wrap gap-1.5 text-body-md text-text">
                <?php foreach (CHECKLIST_CONFORMIDADE as $chave => $rotulo) { ?>
                    <?php if ($resumo['conformidade'][$chave] > 0) { ?>
                        <?= component('pill-status', ['label' => $rotulo . ': ' . $resumo['conformidade'][$chave], 'variant' => $variantes[$chave]]) ?>
                    <?php } ?>
                <?php } ?>
            </dd>
        </div>
    </dl>

    <?php foreach ($grupos as $nomeDoGrupo => $itensDoGrupo) { ?>
        <section class="rounded-xl border border-border bg-surface p-4 sm:p-6">
            <?php if ($nomeDoGrupo !== '') { ?>
                <h2 class="mb-2 text-heading-sm text-text"><?= e($nomeDoGrupo) ?></h2>
            <?php } ?>
            <ul class="divide-y divide-border">
                <?php foreach ($itensDoGrupo as $item) { ?>
                    <?php
                    $linha = $respostas[(int) $item['id']] ?? null;
                    $texto = checklistRotuloDaResposta($item, $linha['resposta'] ?? null);
                    $observacao = (string) ($linha['observacao'] ?? '');
                    ?>
                    <li class="flex flex-col gap-1 py-2.5">
                        <p class="text-label-md text-text"><?= e($item['nome']) ?></p>
                        <?php if ($texto === '') { ?>
                            <p class="text-body-md text-muted">Sem resposta</p>
                        <?php } elseif ($item['tipo'] === 'conformidade') { ?>
                            <div><?= component('pill-status', ['label' => $texto, 'variant' => $variantes[$linha['resposta']] ?? 'neutral']) ?></div>
                        <?php } else { ?>
                            <p class="text-body-md text-text"><?= e($texto) ?></p>
                        <?php } ?>
                        <?php if ($observacao !== '') { ?>
                            <p class="text-caption text-muted"><?= e('Obs.' . (! empty($linha['observacaoCliente']) ? ' (vai para a via do cliente)' : ' (interna)') . ': ' . $observacao) ?></p>
                        <?php } ?>
                        <?php $this->load->view('checklists/partes/fotos', ['fotos' => $fotosPorLocal[(int) $item['id']] ?? [], 'editavel' => false, 'restantes' => 0]); ?>
                    </li>
                <?php } ?>
            </ul>
        </section>
    <?php } ?>

    <?php if (($fotosPorLocal['geral'] ?? []) !== []) { ?>
        <section class="rounded-xl border border-border bg-surface p-4 sm:p-6" aria-labelledby="fotos-gerais">
            <h2 id="fotos-gerais" class="mb-2 text-heading-sm text-text">Fotos do equipamento</h2>
            <?php $this->load->view('checklists/partes/fotos', ['fotos' => $fotosPorLocal['geral'], 'editavel' => false, 'restantes' => 0]); ?>
        </section>
    <?php } ?>

    <?php if (($preenchimento->observacoes ?? '') !== '') { ?>
        <section class="rounded-xl border border-border bg-surface p-4 sm:p-6">
            <h2 class="text-heading-sm text-text">Observações gerais (internas)</h2>
            <p class="mt-1 whitespace-pre-line text-body-md text-text"><?= e($preenchimento->observacoes) ?></p>
        </section>
    <?php } ?>
</div>
