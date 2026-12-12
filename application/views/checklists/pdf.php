<?php
/**
 * PDF do checklist (mPDF). Segue o molde dos PDFs de relatório
 * (relatorios/imprimir/*): CSS achatado em assets/dist/pdf.css, só classes
 * rel-* e tabelas; o mPDF não lê grade nem colunas flexíveis. As fotos entram
 * pelo caminho no disco (nunca por URL: o mPDF aqui não acessa a rede).
 *
 * Com $viaCliente, $itens e $fotosPorLocal já vêm filtrados e as observações
 * gerais internas e as fotos gerais não são impressas.
 *
 * @var object|null                       $emitente
 * @var object                            $os
 * @var object                            $preenchimento
 * @var array<string, mixed>              $snapshot
 * @var list<array<string, mixed>>        $itens
 * @var array<int, array<string, mixed>>  $respostas
 * @var array<int|string, list<object>>   $fotosPorLocal  cada foto com arquivoNoDisco (string|null)
 * @var bool                              $viaCliente
 */
$concluido = $preenchimento->status === 'concluido';
$quando = static fn (?string $data) => $data ? date('d/m/Y H:i', strtotime($data)) : '';
$numeroDaOs = str_pad((string) (int) $preenchimento->idOs, 4, '0', STR_PAD_LEFT);
$grupos = checklistAgruparPorGrupo($itens);
$reconstruido = checklistEhReconstruido($snapshot);
$nomeDoModelo = (string) ($preenchimento->modeloNome ?? $snapshot['modelo']['nome'] ?? '');
$titulo = 'Checklist de ' . checklistEtapaRotulo((string) $preenchimento->etapa) . ' - OS ' . $numeroDaOs . ($viaCliente ? ' (via do cliente)' : '');
$fotosGerais = $viaCliente ? [] : ($fotosPorLocal['geral'] ?? []);
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="UTF-8" />
    <title>Map-OS</title>
    <link rel="stylesheet" href="<?= e(base_url('assets/dist/pdf.css')) ?>" />
</head>

<body>
    <?php $this->load->view('relatorios/imprimir/imprimirTopo', ['emitente' => $emitente]); ?>
    <h1 class="rel-titulo"><?= e($titulo) ?></h1>

    <table class="rel-tabela">
        <tbody>
            <tr>
                <td class="rel-td"><b>Cliente:</b> <?= e($os->nomeCliente) ?></td>
                <td class="rel-td"><b>Modelo:</b> <?= e($nomeDoModelo) ?></td>
            </tr>
            <tr>
                <td class="rel-td"><b>Técnico:</b> <?= e($concluido ? ($preenchimento->concluidoPorNome ?? $preenchimento->tecnicoNome ?? '') : ($preenchimento->tecnicoNome ?? '')) ?></td>
                <td class="rel-td"><b><?= e($concluido ? 'Concluído em:' : 'Situação:') ?></b> <?= e($concluido ? $quando($preenchimento->dataConclusao) : 'Rascunho, não concluído') ?></td>
            </tr>
        </tbody>
    </table>

    <?php if ($reconstruido) { ?>
        <p><b>Registro do sistema antigo:</b> as perguntas foram reconstruídas a partir do modelo atual e podem ter mudado desde a data do preenchimento.</p>
    <?php } ?>
    <?php if ($itens === []) { ?>
        <p><?= e($viaCliente ? 'Nenhuma pergunta deste checklist está marcada para a via do cliente.' : 'Este checklist não tem respostas registradas.') ?></p>
    <?php } ?>

    <?php foreach ($grupos as $nomeDoGrupo => $itensDoGrupo) { ?>
        <table class="rel-tabela">
            <thead>
                <tr>
                    <th class="rel-th"><?= e($nomeDoGrupo !== '' ? $nomeDoGrupo : 'Verificação') ?></th>
                    <th class="rel-th">Resultado</th>
                    <th class="rel-th">Observação</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($itensDoGrupo as $item) { ?>
                    <?php $linha = $respostas[(int) $item['id']] ?? null; ?>
                    <tr>
                        <td class="rel-td"><?= e($item['nome']) ?></td>
                        <td class="rel-td"><?= e(checklistRotuloDaResposta($item, $linha['resposta'] ?? null) ?: '—') ?></td>
                        <td class="rel-td"><?= e((string) ($linha['observacao'] ?? '')) ?></td>
                    </tr>
                    <?php $fotosDoItem = $fotosPorLocal[(int) $item['id']] ?? []; ?>
                    <?php if ($fotosDoItem !== []) { ?>
                        <tr>
                            <td class="rel-td" colspan="3">
                                <?php foreach ($fotosDoItem as $foto) { ?>
                                    <?php if ($foto->arquivoNoDisco !== null) { ?>
                                        <img src="<?= e($foto->arquivoNoDisco) ?>" width="150" alt="">&nbsp;
                                    <?php } ?>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                <?php } ?>
            </tbody>
        </table>
    <?php } ?>

    <?php if ($fotosGerais !== []) { ?>
        <table class="rel-tabela">
            <thead>
                <tr>
                    <th class="rel-th">Fotos do equipamento</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="rel-td">
                        <?php foreach ($fotosGerais as $foto) { ?>
                            <?php if ($foto->arquivoNoDisco !== null) { ?>
                                <img src="<?= e($foto->arquivoNoDisco) ?>" width="150" alt="">&nbsp;
                            <?php } ?>
                        <?php } ?>
                    </td>
                </tr>
            </tbody>
        </table>
    <?php } ?>

    <?php if (! $viaCliente && ($preenchimento->observacoes ?? '') !== '') { ?>
        <p><b>Observações gerais:</b> <?= e($preenchimento->observacoes) ?></p>
    <?php } ?>

    <p class="rel-rodape">Gerado em <?= e(date('d/m/Y H:i')) ?></p>
</body>

</html>
