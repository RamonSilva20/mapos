<?php
/**
 * Impressão do checklist (A4), no molde de os/imprimirOs.php. O PDF sai pelo
 * "Salvar como PDF" do navegador (mesma folha). Só usa classes já presentes em
 * assets/dist/imprimir.css.
 *
 * Com $viaCliente, $itens já vem filtrado para as perguntas visíveis ao
 * cliente, e as observações gerais internas não são impressas.
 *
 * @var object|null                       $emitente
 * @var object                            $os
 * @var object                            $preenchimento
 * @var array<string, mixed>              $snapshot
 * @var list<array<string, mixed>>        $itens
 * @var array<int, array<string, mixed>>  $respostas
 * @var bool                              $viaCliente
 * @var array<int|string, list<object>>     $fotosPorLocal  fotos por idItem, ou 'geral' (já filtradas para a via)
 */
$concluido = $preenchimento->status === 'concluido';
$quando = static fn (?string $data) => $data ? date('d/m/Y H:i', strtotime($data)) : '';
$numeroDaOs = str_pad((string) (int) $preenchimento->idOs, 4, '0', STR_PAD_LEFT);
$grupos = checklistAgruparPorGrupo($itens);
$reconstruido = checklistEhReconstruido($snapshot);
$nomeDoModelo = (string) ($preenchimento->modeloNome ?? $snapshot['modelo']['nome'] ?? '');
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
    <title><?= e($this->config->item('app_name')) ?> - Checklist OS <?= e($numeroDaOs) ?> - <?= e($os->nomeCliente) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="<?= e(base_url('assets/dist/imprimir.css')) ?>">
</head>
<body>
    <div class="doc-folha">
        <header class="doc-cabecalho">
            <?php if ($emitente == null) { ?>
                <div class="w-full bg-danger-soft p-2 text-danger-ink" role="alert">
                    Você precisa configurar os dados do emitente. >>> <a href="<?= e(site_url('mapos/emitente')) ?>">Configurar</a>
                </div>
            <?php } else { ?>
                <div class="flex items-center">
                    <img src="<?= e($emitente->url_logo) ?>" class="h-auto w-[140px] max-w-full" alt="">
                </div>
                <div class="mt-0.5 px-2.5">
                    <span class="text-base"><b><?= e($emitente->nome) ?></b></span><br>
                    <?php if ($emitente->cnpj != '00.000.000/0000-00') { ?>
                        <span>CNPJ: <?= e($emitente->cnpj) ?></span><br>
                    <?php } ?>
                    <span>
                        <?= e($emitente->rua . ', ' . $emitente->numero . ', ' . $emitente->bairro) ?><br>
                        <?= e($emitente->cidade . ' - ' . $emitente->uf . ' - ' . $emitente->cep) ?>
                    </span>
                </div>
                <div class="mt-2.5 max-w-[230px] text-right">
                    <span class="font-bold">Tel: <?= e($emitente->telefone) ?></span><br>
                    <span class="font-bold"><?= e($emitente->email) ?></span>
                </div>
            <?php } ?>
        </header>

        <section class="w-full py-2.5">
            <div class="doc-titulo">
                <?php if ($viaCliente) { ?><span class="doc-so-impressao absolute left-1 text-[13px]">Via cliente</span><?php } ?>
                CHECKLIST DE <?= e(mb_strtoupper(checklistEtapaRotulo((string) $preenchimento->etapa))) ?> · OS #<?= e($numeroDaOs) ?>
            </div>

            <div class="doc-dados">
                <table class="doc-tabela">
                    <tbody>
                        <tr>
                            <td><b>Cliente:</b> <?= e($os->nomeCliente) ?></td>
                            <td><b>Modelo:</b> <?= e($nomeDoModelo) ?></td>
                        </tr>
                        <tr>
                            <td><b>Técnico:</b> <?= e($concluido ? ($preenchimento->concluidoPorNome ?? $preenchimento->tecnicoNome ?? '') : ($preenchimento->tecnicoNome ?? '')) ?></td>
                            <td><b><?= e($concluido ? 'Concluído em:' : 'Situação:') ?></b> <?= e($concluido ? $quando($preenchimento->dataConclusao) : 'Rascunho, não concluído') ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <?php if ($reconstruido) { ?>
                <p class="mt-2.5"><b>Registro do sistema antigo:</b> as perguntas foram reconstruídas a partir do modelo atual e podem ter mudado desde a data do preenchimento.</p>
            <?php } ?>
            <?php if ($itens === []) { ?>
                <p class="mt-2.5"><?= e($viaCliente ? 'Nenhuma pergunta deste checklist está marcada para a via do cliente.' : 'Este checklist não tem respostas registradas.') ?></p>
            <?php } ?>

            <?php foreach ($grupos as $nomeDoGrupo => $itensDoGrupo) { ?>
                <table class="doc-tabela mt-2.5">
                    <thead>
                        <tr>
                            <th class="text-left"><?= e($nomeDoGrupo !== '' ? $nomeDoGrupo : 'Verificação') ?></th>
                            <th class="text-left">Resultado</th>
                            <th class="text-left">Observação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($itensDoGrupo as $item) { ?>
                            <?php $linha = $respostas[(int) $item['id']] ?? null; ?>
                            <tr>
                                <td><?= e($item['nome']) ?></td>
                                <td><?= e(checklistRotuloDaResposta($item, $linha['resposta'] ?? null) ?: '—') ?></td>
                                <td><?= e((string) ($linha['observacao'] ?? '')) ?></td>
                            </tr>
                            <?php if (($fotosPorLocal[(int) $item['id']] ?? []) !== []) { ?>
                                <tr>
                                    <td colspan="3">
                                        <?php foreach ($fotosPorLocal[(int) $item['id']] as $foto) { ?>
                                            <img src="<?= e(site_url('checklists/foto/' . (int) $foto->idAnexo . '/thumb')) ?>" class="h-auto w-[140px] max-w-full" alt="Foto de <?= e($item['nome']) ?>">
                                        <?php } ?>
                                    </td>
                                </tr>
                            <?php } ?>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>

            <?php if (! $viaCliente && ($fotosPorLocal['geral'] ?? []) !== []) { ?>
                <p class="mt-2.5"><b>Fotos do equipamento:</b></p>
                <div>
                    <?php foreach ($fotosPorLocal['geral'] as $foto) { ?>
                        <img src="<?= e(site_url('checklists/foto/' . (int) $foto->idAnexo . '/thumb')) ?>" class="h-auto w-[140px] max-w-full" alt="Foto do equipamento">
                    <?php } ?>
                </div>
            <?php } ?>

            <?php if (! $viaCliente && ($preenchimento->observacoes ?? '') !== '') { ?>
                <p class="mt-2.5"><b>Observações gerais:</b> <?= e($preenchimento->observacoes) ?></p>
            <?php } ?>
        </section>

        <footer class="doc-rodape">
            <span class="doc-assinatura">Assinatura do cliente</span>
            <span class="doc-assinatura">Assinatura do técnico</span>
        </footer>
    </div>
    <script src="<?= e(base_url('assets/js/imprimir.js')) ?>"></script>
</body>
</html>
