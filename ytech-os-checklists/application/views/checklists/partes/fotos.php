<?php
/**
 * Fotos de uma pergunta (ou, sem pergunta, as fotos gerais do checklist):
 * miniaturas com link para a foto inteira e, no rascunho, o envio de novas
 * fotos e a exclusão. Quem envia e exclui é o módulo checklists/fotos, que
 * troca o conteúdo do contêiner [data-fotos] pelo que Checklists::enviarFoto
 * devolve (este mesmo partial).
 *
 * @var list<object> $fotos      fotos deste lugar (os_checklist_anexos)
 * @var bool         $editavel   rascunho e quem pode preencher
 * @var int          $restantes  quantas fotos ainda cabem aqui
 */
if ($fotos === [] && ! $editavel) {
    return;
}
?>
<?php if ($fotos !== []) { ?>
    <ul class="grid grid-cols-3 gap-2 sm:grid-cols-4" aria-label="Fotos">
        <?php foreach ($fotos as $indice => $foto) { ?>
            <?php
            $nome = 'Foto ' . ($indice + 1);
            $ausente = armazenamentoArquivoDoAnexo($foto) === null;
            $miniatura = ! $ausente && $foto->thumb && armazenamentoArquivoDoAnexo($foto, true) !== null ? site_url('checklists/foto/' . (int) $foto->idAnexo . '/thumb') : null;
            ?>
            <li class="flex min-w-0 flex-col overflow-hidden rounded-lg border border-border bg-surface">
                <?php if ($ausente) { ?>
                    <div class="flex aspect-[8/5] flex-col items-center justify-center gap-1 bg-surface-subtle p-2 text-center text-muted">
                        <?= icon('triangle-alert', ['class' => 'size-6']) ?>
                        <span class="text-caption">Arquivo não encontrado</span>
                    </div>
                <?php } else { ?>
                    <a href="<?= e(site_url('checklists/foto/' . (int) $foto->idAnexo)) ?>" target="_blank" rel="noopener" class="flex aspect-[8/5] items-center justify-center bg-surface-subtle text-muted">
                        <?php if ($miniatura !== null) { ?>
                            <img src="<?= e($miniatura) ?>" alt="<?= e($nome) ?>" loading="lazy" class="size-full object-cover">
                        <?php } else { ?>
                            <?= icon('camera', ['class' => 'size-8']) ?>
                            <span class="sr-only"><?= e('Abrir ' . $nome) ?></span>
                        <?php } ?>
                    </a>
                <?php } ?>
                <?php if ($editavel) { ?>
                    <div class="flex items-center justify-between gap-1 p-1 pl-2">
                        <span class="min-w-0 truncate text-caption text-muted"><?= e($nome) ?></span>
                        <?= component('button', ['label' => 'Excluir ' . $nome, 'icon' => 'trash-2', 'icon_only' => true, 'variant' => 'ghost', 'size' => 'sm', 'class' => 'hover:text-danger-ink', 'attrs' => ['data-foto-excluir' => (string) (int) $foto->idAnexo]]) ?>
                    </div>
                <?php } ?>
            </li>
        <?php } ?>
    </ul>
<?php } ?>
<?php if ($editavel) { ?>
    <?php if ($restantes > 0) { ?>
        <label class="mt-2 flex flex-col gap-1 text-caption text-muted">
            <span class="inline-flex items-center gap-1.5"><?= icon('camera', ['class' => 'size-4']) ?> Adicionar fotos (JPG ou PNG, até <?= e((string) $restantes) ?>)</span>
            <input type="file" multiple accept="image/jpeg,image/png" data-foto-input class="block w-full text-body-md text-text">
        </label>
    <?php } else { ?>
        <p class="mt-2 text-caption text-muted">Limite de fotos atingido.</p>
    <?php } ?>
<?php } ?>
