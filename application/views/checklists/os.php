<?php
/**
 * Checklists de uma OS: entrada, diagnóstico e saída, com o histórico de
 * preenchimentos de cada etapa e o início de um novo.
 *
 * @var object                          $os
 * @var array<string, list<object>>     $porEtapa  checklists da OS por etapa
 * @var array<string, list<object>>     $modelos   modelos ativos por etapa (vazio sem aChecklist)
 * @var array{iniciar: bool, editar: bool, excluir: bool, modelos: bool} $pode
 */
$idOs = (int) $os->idOs;
$quando = static fn (?string $data) => $data ? date('d/m/Y H:i', strtotime($data)) : '';
?>
<div class="flex max-w-4xl flex-col gap-4 pt-2 pb-8">
    <header class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="font-display text-heading-xl text-text">Checklists da OS #<?= e(str_pad((string) $idOs, 4, '0', STR_PAD_LEFT)) ?></h1>
            <p class="text-caption text-muted"><?= e($os->nomeCliente) ?></p>
        </div>
        <?= component('button', ['label' => 'Voltar à OS', 'icon' => 'file-text', 'variant' => 'outline', 'href' => site_url('os/visualizar/' . $idOs)]) ?>
    </header>

    <?php foreach (CHECKLIST_ETAPAS as $etapa => $rotuloDaEtapa) { ?>
        <?php $lista = $porEtapa[$etapa] ?? []; ?>
        <section class="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 sm:p-6" aria-labelledby="etapa-<?= e($etapa) ?>">
            <h2 id="etapa-<?= e($etapa) ?>" class="text-heading-sm text-text">Checklist de <?= e(mb_strtolower($rotuloDaEtapa)) ?></h2>

            <?php if ($lista === []) { ?>
                <p class="text-body-md text-muted">Nenhum checklist de <?= e(mb_strtolower($rotuloDaEtapa)) ?> nesta OS.</p>
            <?php } else { ?>
                <ul class="divide-y divide-border rounded-lg border border-border">
                    <?php foreach ($lista as $c) { ?>
                        <li class="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5">
                            <div class="min-w-0">
                                <p class="text-label-md text-text"><?= e($c->modeloNome) ?></p>
                                <p class="text-caption text-muted">
                                    <?= e(($c->status === 'concluido' ? 'Concluído em ' . $quando($c->dataConclusao) . ' por ' . ($c->concluidoPorNome ?? '—') : 'Iniciado em ' . $quando($c->dataPreenchimento) . ' por ' . ($c->tecnicoNome ?? '—'))) ?>
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <?= component('pill-status', $c->status === 'concluido' ? ['label' => 'Concluído', 'variant' => 'success'] : ['label' => 'Rascunho', 'variant' => 'warning']) ?>
                                <?= component('button', ['label' => 'Ver checklist de ' . mb_strtolower($rotuloDaEtapa), 'icon' => 'eye', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'href' => site_url('checklists/visualizar/' . (int) $c->idOsChecklist)]) ?>
                                <?php if ($c->status === 'rascunho' && $pode['editar']) { ?>
                                    <?= component('button', ['label' => 'Continuar preenchendo', 'icon' => 'pencil', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'href' => site_url('checklists/preencher/' . (int) $c->idOsChecklist)]) ?>
                                <?php } ?>
                                <?php if ($c->status === 'rascunho' && $pode['excluir']) { ?>
                                    <?= component('button', ['label' => 'Excluir rascunho', 'icon' => 'trash-2', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'class' => 'hover:text-danger-ink', 'attrs' => [
                                        'data-modal-abrir' => 'excluir-checklist',
                                        'data-valor-id' => (string) (int) $c->idOsChecklist,
                                        'data-valor-nome' => $c->modeloNome,
                                    ]]) ?>
                                <?php } ?>
                            </div>
                        </li>
                    <?php } ?>
                </ul>
            <?php } ?>

            <?php if ($pode['iniciar']) { ?>
                <?php $opcoes = [];
                foreach ($modelos[$etapa] ?? [] as $m) {
                    $opcoes[(string) $m->idChecklist] = $m->nomeModelo . ($m->tipoEquipamento ? ' (' . $m->tipoEquipamento . ')' : '');
                } ?>
                <?php if ($opcoes === []) { ?>
                    <p class="text-caption text-muted">
                        Nenhum modelo ativo para esta etapa.
                        <?php if ($pode['modelos']) { ?>
                            <?= component('link', ['label' => 'Criar um modelo', 'href' => site_url('checklists/adicionarModelo')]) ?>.
                        <?php } ?>
                    </p>
                <?php } else { ?>
                    <form method="post" action="<?= e(site_url('checklists/iniciar')) ?>" class="grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                        <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">
                        <input type="hidden" name="idOs" value="<?= e((string) $idOs) ?>">
                        <input type="hidden" name="etapa" value="<?= e($etapa) ?>">
                        <?= component('select', ['name' => 'idChecklist', 'id' => 'modelo-' . $etapa, 'label' => 'Modelo', 'options' => $opcoes, 'required' => true]) ?>
                        <?= component('button', ['label' => 'Iniciar checklist', 'icon' => 'plus', 'variant' => 'outline', 'type' => 'submit']) ?>
                    </form>
                <?php } ?>
            <?php } ?>
        </section>
    <?php } ?>
    <?php if (($porEtapa['outras'] ?? []) !== []) { ?>
        <section class="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 sm:p-6" aria-labelledby="etapa-outras">
            <h2 id="etapa-outras" class="text-heading-sm text-text">Registros do sistema antigo</h2>
            <p class="text-caption text-muted">Checklists criados antes deste módulo, sem etapa informada.</p>
            <ul class="divide-y divide-border rounded-lg border border-border">
                <?php foreach ($porEtapa['outras'] as $c) { ?>
                    <li class="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5">
                        <div class="min-w-0">
                            <p class="text-label-md text-text"><?= e($c->modeloNome ?? 'Checklist') ?></p>
                            <p class="text-caption text-muted"><?= e('Registrado em ' . $quando($c->dataPreenchimento) . ' por ' . ($c->tecnicoNome ?? '—')) ?></p>
                        </div>
                        <?= component('button', ['label' => 'Ver checklist do sistema antigo', 'icon' => 'eye', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'href' => site_url('checklists/visualizar/' . (int) $c->idOsChecklist)]) ?>
                    </li>
                <?php } ?>
            </ul>
        </section>
    <?php } ?>
</div>

<?php if ($pode['excluir']) { ?>
    <form id="form-excluir-checklist" method="post" action="<?= e(site_url('checklists/excluir')) ?>" hidden>
        <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">
        <input type="hidden" name="id" value="" data-modal-de="excluir-checklist" data-modal-valor="id">
    </form>
    <?= component('modal-confirm', [
        'id' => 'excluir-checklist',
        'title' => 'Excluir rascunho?',
        'message' => [
            new HtmlSeguro('<strong class="font-semibold text-text" data-modal-valor="nome"></strong>'),
            ' será removido, com as respostas já salvas. Só rascunhos podem ser excluídos; checklists concluídos ficam no histórico. Essa ação não pode ser desfeita.',
        ],
        'confirm_label' => 'Excluir',
        'confirm_attrs' => ['form' => 'form-excluir-checklist'],
    ]) ?>
<?php } ?>
