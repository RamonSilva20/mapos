<?php
/**
 * Painel inicial (#2847), com os componentes da v5.
 *
 * - Botão de olho no cabeçalho (#3022): oculta os valores em dinheiro
 *   (saldo, balanço, lançamentos), só neste navegador.
 * - Cards de resumo (kpi-card): OS em andamento, orçamentos, vendas em aberto
 *   e saldo do mês. Cada um só com a permissão de ver o módulo.
 * - Agenda das entregas de OS (FullCalendar 6), com filtro de status; o
 *   evento abre um modal com os dados da OS.
 * - Balanço do ano (receitas, despesas e saldo por mês) e OS por status,
 *   em Chart.js 4. Os números vão para o módulo em page_data e também numa
 *   tabela para leitores de tela.
 * - Listas do que pede atenção: OS em andamento, vendas em aberto,
 *   lançamentos a vencer e estoque baixo.
 *
 * O módulo painel/painel carrega o Chart.js e o FullCalendar de
 * assets/vendor só quando a tela tem gráfico ou agenda.
 *
 * @var string              $hoje
 * @var array<string, bool> $pode
 * @var bool                 $instalador_no_servidor Pasta install/ ainda existe (aviso a quem tem cSistema)
 * @var list<string>         $avisos_sistema Migrations pendentes e .env com valores antigos (só para quem tem cSistema)
 */
$caixa = 'rounded-xl border border-border bg-surface p-4 sm:p-6';

// Cor da bolinha de contagem de cada aba, na variante do status (facilita
// identificar o status pela cor). Classes com nome completo para o Tailwind
// enxergar; variantes azulescuro/roxo só existem com as cores de status novas.
$contagemAbaCor = [
    'success' => 'bg-success-soft text-success-ink',
    'warning' => 'bg-warning-soft text-warning-ink',
    'danger' => 'bg-danger-soft text-danger-ink',
    'info' => 'bg-info-soft text-info-ink',
    'progress' => 'bg-progress-soft text-progress-ink',
    'neutral' => 'bg-neutral-soft text-neutral-ink',
    'azulescuro' => 'bg-azulescuro-soft text-azulescuro-ink',
    'roxo' => 'bg-roxo-soft text-roxo-ink',
];
$contagemAbaClasse = static fn (string $variante): string => 'inline-flex min-w-5 items-center justify-center rounded-full px-1.5 text-xs font-semibold leading-5 tabular-nums ' . ($contagemAbaCor[$variante] ?? $contagemAbaCor['neutral']);

// Tendência e sparkline do "Saldo do mês": só quando a série do ano (balanço)
// está disponível e é o ano atual.
$saldoTrend = null;
$saldoSpark = null;
if ($pode['lancamentos'] && $pode['balanco'] && isset($balanco['saldo'], $ano) && (int) $ano === (int) date('Y')) {
    $idxMes = (int) date('n') - 1;
    $inicioMes = max(0, $idxMes - 5);
    $trechoSaldo = array_slice($balanco['saldo'], $inicioMes, $idxMes - $inicioMes + 1);
    $saldoSpark = count($trechoSaldo) >= 2 ? $trechoSaldo : null;
    if ($idxMes > 0) {
        $saldoTrend = tendenciaKpi($mes['saldo'], $balanco['saldo'][$idxMes - 1], true, 'vs. mês anterior');
    }
}

// Cards clicáveis com acento de status (kpi-card, prop accent).
$kpis = [];
if ($pode['os']) {
    // Etapa aguardando (na v5, "Aguardando Peças").
    $aguardando = painelSomar($os_por_status, array_map(static fn (object $s): string => $s->nome, osStatusDasEtapas('aguardando')));
    $kpis[] = [
        'label' => 'OS em andamento',
        'value' => painelSomar($os_por_status, painelOsStatusDoGrupo('andamento')),
        'icon' => 'wrench',
        'accent' => 'progress',
        'href' => site_url('os') . listagemQuery(['status' => 'andamento']),
        'caption' => $aguardando === 0 ? 'Nenhuma aguardando peças' : $aguardando . ' aguardando peças',
    ];
    $kpis[] = [
        'label' => 'Orçamentos',
        'value' => painelSomar($os_por_status, painelOsStatusDoGrupo('orcamento')),
        'icon' => 'file-text',
        'accent' => 'info',
        'href' => site_url('os') . listagemQuery(['status' => 'orcamento']),
        'caption' => 'Em orçamento ou negociação',
    ];
}
if ($pode['vendas']) {
    $kpis[] = [
        'label' => 'Vendas em aberto',
        'value' => painelSomar($vendas_por_status, PAINEL_VENDAS_ABERTAS),
        'icon' => 'shopping-cart',
        'accent' => 'success',
        'href' => site_url('vendas') . listagemQuery(['status' => 'abertas']),
        'caption' => 'Ainda não faturadas',
    ];
}
if ($pode['lancamentos']) {
    $kpis[] = [
        'label' => 'Saldo do mês',
        'value' => dinheiro($mes['saldo']),
        'icon' => 'circle-dollar-sign',
        'accent' => 'info',
        'href' => site_url('financeiro/lancamentos') . listagemQuery(['periodo' => 'mes']),
        'caption' => 'A receber: ' . dinheiro($visao_geral['a_receber']),
        'sensitive' => true,
        'trend' => $saldoTrend,
        'spark' => $saldoSpark,
    ];
}

$dadosDoModulo = [];
if ($pode['balanco']) {
    $dadosDoModulo['balanco'] = $balanco;
}
if ($pode['os']) {
    $dadosDoModulo['os'] = $os_grafico;
}
?>
<div class="flex flex-col gap-4 pt-2 pb-8" <?= js_module('painel/painel') ?>>
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="font-display text-heading-xl text-text">Painel</h1>
            <p class="text-caption text-muted"><?= e(ucfirst(painelDataPorExtenso($hoje))) ?></p>
        </div>
        <?php if ($pode['lancamentos'] || $pode['balanco']) { ?>
            <?php // Os dois botões se alternam por CSS (html[data-valores]); o módulo só troca o atributo e guarda a escolha no navegador.?>
            <div>
                <?= component('button', ['label' => 'Ocultar valores', 'icon' => 'eye-off', 'variant' => 'ghost', 'class' => 'painel-valores-ocultar', 'attrs' => ['data-valores-alternar' => true]]) ?>
                <?= component('button', ['label' => 'Mostrar valores', 'icon' => 'eye', 'variant' => 'ghost', 'class' => 'painel-valores-mostrar', 'attrs' => ['data-valores-alternar' => true]]) ?>
            </div>
        <?php } ?>
    </header>

    <?php foreach ($avisos_sistema ?? [] as $aviso) { ?>
        <?= component('alert', ['variant' => 'warning', 'message' => $aviso]) ?>
    <?php } ?>

    <?php if (! empty($instalador_no_servidor)) { ?>
        <?= component('alert', ['variant' => 'warning', 'message' => 'A pasta install ainda está no servidor. Ela já não funciona, mas apague-a do servidor para não deixar arquivos desnecessários expostos.']) ?>
    <?php } ?>

    <?php if ($kpis !== []) { ?>
        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <?php foreach ($kpis as $kpi) { ?>
                <?= component('kpi-card', $kpi) ?>
            <?php } ?>
        </div>
    <?php } ?>

    <?php if ($pode['os']) { ?>
        <div class="grid gap-4 xl:grid-cols-3">
            <section class="<?= e($caixa) ?> min-w-0 xl:col-span-2" aria-labelledby="titulo-agenda">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 id="titulo-agenda" class="text-heading-sm text-text">Agenda de entregas</h2>
                        <p class="text-caption text-muted">OS pela data final. Clique numa OS para ver os detalhes.</p>
                    </div>
                    <div class="sm:w-56">
                        <?= component('select', [
                            'name' => 'status',
                            'id' => 'agenda-status',
                            'label' => 'Status',
                            'placeholder' => 'Todos os status',
                            'options' => array_column(array_map(static fn (object $s): array => ['nome' => $s->nome], osStatusLista()), 'nome', 'nome'),
                            'attrs' => ['data-agenda-status' => true],
                        ]) ?>
                    </div>
                </div>
                <div class="painel-agenda mt-4 min-h-96" data-agenda="<?= e(site_url('mapos/calendario')) ?>" aria-live="polite">
                    <p class="text-caption text-muted" data-agenda-carregando>Carregando a agenda…</p>
                </div>
            </section>

            <section class="<?= e($caixa) ?> min-w-0" aria-labelledby="titulo-os-status">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="titulo-os-status" class="text-heading-sm text-text">OS por status</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        <?php // Mês atual ⇄ mês passado (#3037): troca a série do gráfico (mapos/painelGraficoOs).?>
                        <div class="inline-flex rounded-md border border-border p-0.5" role="group" aria-label="Mês do gráfico de OS" data-grafico-mes data-grafico-mes-url="<?= e(site_url('mapos/painelGraficoOs')) ?>">
                            <button type="button" data-grafico-mes-opcao="atual" aria-pressed="<?= ($os_mes ?? 'atual') === 'passado' ? 'false' : 'true' ?>" class="rounded px-2.5 py-1 text-caption font-medium text-muted hover:text-text aria-pressed:bg-surface-subtle aria-pressed:font-semibold aria-pressed:text-text focus-visible:outline-3 focus-visible:-outline-offset-3 focus-visible:outline-ring">Mês atual</button>
                            <button type="button" data-grafico-mes-opcao="passado" aria-pressed="<?= ($os_mes ?? 'atual') === 'passado' ? 'true' : 'false' ?>" class="rounded px-2.5 py-1 text-caption font-medium text-muted hover:text-text aria-pressed:bg-surface-subtle aria-pressed:font-semibold aria-pressed:text-text focus-visible:outline-3 focus-visible:-outline-offset-3 focus-visible:outline-ring">Mês passado</button>
                        </div>
                        <?php // Qtd. ⇄ R$ (#3037): quantidade ou valor; em R$ o botão de ocultar valores desabilita o modo (painel/painel.js).?>
                        <div class="inline-flex rounded-md border border-border p-0.5" role="group" aria-label="Medida do gráfico de OS" data-grafico-toggle="os">
                            <button type="button" data-grafico-modo="qtd" aria-pressed="true" class="rounded px-2.5 py-1 text-caption font-medium text-muted hover:text-text aria-pressed:bg-surface-subtle aria-pressed:font-semibold aria-pressed:text-text focus-visible:outline-3 focus-visible:-outline-offset-3 focus-visible:outline-ring">Qtd.</button>
                            <button type="button" data-grafico-modo="valor" aria-pressed="false" class="rounded px-2.5 py-1 text-caption font-medium text-muted hover:text-text aria-pressed:bg-surface-subtle aria-pressed:font-semibold aria-pressed:text-text focus-visible:outline-3 focus-visible:-outline-offset-3 focus-visible:outline-ring disabled:pointer-events-none disabled:opacity-40">R$</button>
                        </div>
                    </div>
                </div>
                <div class="relative mx-auto mt-4 aspect-square max-w-72" data-grafico-os-area>
                    <canvas data-grafico="os" role="img" aria-label="Gráfico de OS por status"></canvas>
                    <p data-grafico-os-vazio hidden class="absolute inset-0 flex items-center justify-center text-center text-caption text-muted">Nenhuma OS neste mês.</p>
                </div>
                <details class="mt-4">
                    <summary class="cursor-pointer text-caption text-muted hover:text-text">Ver como tabela</summary>
                    <div class="mt-2 overflow-x-auto" data-grafico-os-tabela>
                        <?php $this->load->view('mapos/partes/painel-os-tabela', ['os_grafico' => $os_grafico]); ?>
                    </div>
                </details>
            </section>
        </div>
    <?php } ?>

    <?php if ($pode['balanco']) { ?>
        <section class="<?= e($caixa) ?> min-w-0" aria-labelledby="titulo-balanco">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 id="titulo-balanco" class="text-heading-sm text-text"><?= e('Balanço de ' . $ano) ?></h2>
                    <p class="text-caption text-muted">Receitas e despesas pagas, pelo mês do pagamento.</p>
                </div>
                <form method="get" action="<?= e(site_url('mapos')) ?>" class="flex items-end gap-2">
                    <div class="w-32">
                        <?= component('select', [
                            'name' => 'ano',
                            'id' => 'balanco-ano',
                            'label' => 'Ano',
                            'options' => array_combine(array_map('strval', $anos), array_map('strval', $anos)),
                            'selected' => (string) $ano,
                        ]) ?>
                    </div>
                    <?= component('button', ['label' => 'Ver', 'variant' => 'outline', 'type' => 'submit']) ?>
                </form>
            </div>
            <?php if (array_sum($balanco['receitas']) + array_sum($balanco['despesas']) == 0) { ?>
                <?= component('empty-state', ['title' => 'Nada pago em ' . $ano, 'message' => 'Os lançamentos pagos do ano aparecem aqui, mês a mês.', 'icon' => 'chart-column', 'class' => 'border-0']) ?>
            <?php } else { ?>
                <div class="relative mt-4 h-72" data-valor-grafico>
                    <canvas data-grafico="balanco" role="img" aria-label="<?= e('Gráfico do balanço de ' . $ano) ?>"></canvas>
                </div>
                <p class="painel-valores-aviso mt-4 h-72 items-center justify-center text-caption text-muted">Valores ocultos.</p>
                <div class="sr-only"><table>
                    <caption><?= e('Balanço de ' . $ano) ?></caption>
                    <thead><tr><th scope="col">Mês</th><th scope="col">Receitas</th><th scope="col">Despesas</th><th scope="col">Saldo</th></tr></thead>
                    <tbody>
                        <?php foreach ($balanco['meses'] as $i => $mesNome) { ?>
                            <tr><td><?= e($mesNome) ?></td><td><?= e(dinheiro($balanco['receitas'][$i])) ?></td><td><?= e(dinheiro($balanco['despesas'][$i])) ?></td><td><?= e(dinheiro($balanco['saldo'][$i])) ?></td></tr>
                        <?php } ?>
                    </tbody>
                </table></div>
            <?php } ?>
        </section>
    <?php } ?>

    <div class="grid gap-4 2xl:grid-cols-2">
        <?php if ($pode['os']) { ?>
            <section class="<?= e($caixa) ?> min-w-0" aria-labelledby="titulo-lista-os">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="titulo-lista-os" class="text-heading-sm text-text">Ordens de serviço</h2>
                    <?= component('button', ['label' => 'Ver todas', 'variant' => 'ghost', 'size' => 'sm', 'href' => site_url('os')]) ?>
                </div>
                <div role="tablist" aria-label="Status das ordens de serviço" data-painel-abas="os" data-painel-url="<?= e(site_url('mapos/painelOs')) ?>" class="mt-3 flex gap-1 overflow-x-auto shadow-[inset_0_-1px_0_var(--color-border)] [scrollbar-width:none]">
                    <?php foreach (painelStatusAbas(painelAbasStatus(painelOsAbas(), painelOsCores()), $os_abas_contagem, $os_status_ativo) as $aba) { ?>
                        <button type="button" role="tab" id="aba-os-<?= e(md5($aba['status'])) ?>" aria-selected="<?= $aba['active'] ? 'true' : 'false' ?>" aria-controls="painel-lista-os" tabindex="<?= $aba['active'] ? '0' : '-1' ?>" data-painel-aba data-status="<?= e($aba['status']) ?>" class="relative inline-flex items-center gap-2 whitespace-nowrap rounded-t-md px-3.5 py-3 text-[0.9375rem] leading-tight font-medium text-muted hover:text-text aria-selected:font-semibold aria-selected:text-text after:absolute after:inset-x-2.5 after:bottom-0 after:h-0.5 after:rounded-full after:bg-transparent aria-selected:after:bg-primary focus-visible:outline-3 focus-visible:-outline-offset-3 focus-visible:outline-ring">
                            <?= e($aba['status']) ?><span class="<?= e($contagemAbaClasse($aba['variante'])) ?>" data-painel-aba-contagem="<?= e($aba['status']) ?>"><?= e((string) $aba['count']) ?></span>
                        </button>
                    <?php } ?>
                </div>
                <div id="painel-lista-os" role="tabpanel" aria-label="Lista de ordens de serviço" aria-live="polite" class="mt-3 min-h-40" data-painel-lista="os">
                    <?php $this->load->view('mapos/partes/painel-os', ['os_lista' => $os_lista, 'hoje' => $hoje, 'acoes_os' => $acoes_os]); ?>
                </div>
            </section>
        <?php } ?>

        <?php if ($pode['vendas']) { ?>
            <section class="<?= e($caixa) ?> min-w-0" aria-labelledby="titulo-lista-vendas">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="titulo-lista-vendas" class="text-heading-sm text-text">Vendas</h2>
                    <?= component('button', ['label' => 'Ver todas', 'variant' => 'ghost', 'size' => 'sm', 'href' => site_url('vendas')]) ?>
                </div>
                <div role="tablist" aria-label="Status das vendas" data-painel-abas="vendas" data-painel-url="<?= e(site_url('mapos/painelVendas')) ?>" class="mt-3 flex gap-1 overflow-x-auto shadow-[inset_0_-1px_0_var(--color-border)] [scrollbar-width:none]">
                    <?php foreach (painelStatusAbas(painelAbasStatus(PAINEL_VENDAS_ABAS, VENDA_STATUS_VARIANTES), $vendas_por_status, $vendas_status_ativo) as $aba) { ?>
                        <button type="button" role="tab" id="aba-vendas-<?= e(md5($aba['status'])) ?>" aria-selected="<?= $aba['active'] ? 'true' : 'false' ?>" aria-controls="painel-lista-vendas" tabindex="<?= $aba['active'] ? '0' : '-1' ?>" data-painel-aba data-status="<?= e($aba['status']) ?>" class="relative inline-flex items-center gap-2 whitespace-nowrap rounded-t-md px-3.5 py-3 text-[0.9375rem] leading-tight font-medium text-muted hover:text-text aria-selected:font-semibold aria-selected:text-text after:absolute after:inset-x-2.5 after:bottom-0 after:h-0.5 after:rounded-full after:bg-transparent aria-selected:after:bg-primary focus-visible:outline-3 focus-visible:-outline-offset-3 focus-visible:outline-ring">
                            <?= e($aba['status']) ?><span class="<?= e($contagemAbaClasse($aba['variante'])) ?>"><?= e((string) $aba['count']) ?></span>
                        </button>
                    <?php } ?>
                </div>
                <div id="painel-lista-vendas" role="tabpanel" aria-label="Lista de vendas" aria-live="polite" class="mt-3 min-h-40" data-painel-lista="vendas">
                    <?php $this->load->view('mapos/partes/painel-vendas', ['vendas_lista' => $vendas_lista, 'acoes_vendas' => $acoes_vendas]); ?>
                </div>
            </section>
        <?php } ?>

        <?php if ($pode['lancamentos']) { ?>
            <section class="<?= e($caixa) ?> min-w-0" aria-labelledby="titulo-lista-lancamentos">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="titulo-lista-lancamentos" class="text-heading-sm text-text">Lançamentos a vencer</h2>
                    <?= component('button', ['label' => 'Ver todos', 'variant' => 'ghost', 'size' => 'sm', 'href' => site_url('financeiro/lancamentos') . listagemQuery(['periodo' => 'ano', 'status' => 'pendente'])]) ?>
                </div>
                <div class="mt-3">
                    <?= component('data-table', [
                        'caption' => 'Lançamentos em aberto, do vencimento mais recente',
                        'dense' => true,
                        'rows' => $lancamentos_lista,
                        'columns' => [
                            ['label' => 'Vencimento', 'align' => 'right', 'nowrap' => true, 'render' => fn ($l) => substr((string) $l->data_vencimento, 0, 10) < $hoje
                                ? component('pill-status', ['label' => 'Vencido · ' . dataBr($l->data_vencimento), 'variant' => 'warning'])
                                : dataBr($l->data_vencimento)],
                            ['label' => 'Descrição', 'class' => 'min-w-40 [overflow-wrap:anywhere]', 'render' => fn ($l) => trim((string) $l->descricao . ((string) $l->cliente_fornecedor !== '' ? ' · ' . $l->cliente_fornecedor : ''))],
                            ['label' => 'Tipo', 'nowrap' => true, 'render' => fn ($l) => component('pill-status', $l->tipo === 'receita' ? ['label' => 'Receita', 'variant' => 'info'] : ['label' => 'Despesa', 'variant' => 'neutral'])],
                            ['label' => 'Valor', 'align' => 'right', 'nowrap' => true, 'render' => fn ($l) => component('valor-sensivel', ['value' => dinheiro($l->liquido)])],
                        ],
                        'empty' => component('empty-state', ['title' => 'Nenhum lançamento em aberto', 'message' => 'Receitas a receber e despesas a pagar aparecem aqui.', 'icon' => 'circle-dollar-sign', 'class' => 'border-0']),
                    ]) ?>
                </div>
            </section>
        <?php } ?>

        <?php if ($pode['produtos']) { ?>
            <section class="<?= e($caixa) ?> min-w-0" aria-labelledby="titulo-lista-estoque">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="titulo-lista-estoque" class="text-heading-sm text-text">Estoque baixo</h2>
                    <?= component('button', ['label' => 'Ver todos', 'variant' => 'ghost', 'size' => 'sm', 'href' => site_url('produtos') . listagemQuery(['estoque' => 'baixo'])]) ?>
                </div>
                <div class="mt-3">
                    <?= component('data-table', [
                        'caption' => 'Produtos no estoque mínimo ou abaixo',
                        'dense' => true,
                        'rows' => $estoque_lista,
                        'columns' => [
                            ['label' => 'Produto', 'class' => 'min-w-40 [overflow-wrap:anywhere]', 'render' => fn ($p) => component('link', ['label' => (string) $p->descricao, 'href' => site_url('produtos/visualizar/' . (int) $p->idProdutos)])],
                            ['label' => 'Estoque', 'align' => 'right', 'nowrap' => true, 'render' => fn ($p) => (string) (int) $p->estoque],
                            ['label' => 'Mínimo', 'align' => 'right', 'nowrap' => true, 'render' => fn ($p) => (string) (int) $p->estoqueMinimo],
                            ['label' => 'Situação', 'nowrap' => true, 'render' => fn ($p) => component('pill-status', (int) $p->estoque <= 0 ? ['label' => 'Sem estoque', 'variant' => 'warning'] : ['label' => 'Baixo', 'variant' => 'warning'])],
                        ],
                        'empty' => component('empty-state', ['title' => 'Nenhum produto com estoque baixo', 'message' => 'Produtos no estoque mínimo ou abaixo aparecem aqui.', 'icon' => 'package', 'class' => 'border-0']),
                    ]) ?>
                </div>
            </section>
        <?php } ?>
    </div>

    <?php if ($pode === array_fill_keys(array_keys($pode), false)) { ?>
        <?= component('empty-state', ['title' => 'Bem-vindo ao Map-OS', 'message' => 'Seu usuário ainda não tem permissão para ver os módulos do painel. Fale com o administrador.', 'icon' => 'house']) ?>
    <?php } ?>
</div>

<?php if ($dadosDoModulo !== []) { ?>
    <?= page_data('painel-dados', $dadosDoModulo) ?>
<?php } ?>

<?php if ($pode['os']) { ?>
    <?= component('modal', [
        'id' => 'agenda-os',
        'title' => 'OS',
        'size' => 'md',
        // Marcação estática; os dados entram por textContent (módulo
        // painel/painel). Um pill-status por status, escondidos: o módulo
        // mostra o da OS clicada.
        'body' => [
            new HtmlSeguro('<div class="flex flex-col gap-3"><div>'),
            array_map(static fn (object $s) => component('pill-status', osStatusPill($s->nome, $s->cor) + ['attrs' => ['data-agenda-pill' => $s->nome, 'hidden' => true]]), osStatusLista()),
            new HtmlSeguro('</div>'
            . '<dl class="grid gap-3 sm:grid-cols-2">'
            . '<div class="sm:col-span-2"><dt class="text-caption text-muted">Cliente</dt><dd class="text-body-md [overflow-wrap:anywhere] text-text" data-agenda-campo="cliente"></dd></div>'
            . '<div><dt class="text-caption text-muted">Entrada</dt><dd class="text-body-md tabular-nums text-text" data-agenda-campo="dataInicial"></dd></div>'
            . '<div><dt class="text-caption text-muted">Entrega</dt><dd class="text-body-md tabular-nums text-text" data-agenda-campo="dataFinal"></dd></div>'
            . '<div class="sm:col-span-2"><dt class="text-caption text-muted">Equipamento</dt><dd class="text-body-md [overflow-wrap:anywhere] text-text" data-agenda-campo="equipamento"></dd></div>'
            . '<div><dt class="text-caption text-muted">Total</dt><dd class="text-body-md tabular-nums text-text" data-agenda-campo="total"></dd></div>'
            . '<div><dt class="text-caption text-muted">Faturada</dt><dd class="text-body-md text-text" data-agenda-campo="faturado"></dd></div>'
            . '</dl></div>'),
        ],
        'footer' => [
            component('button', ['label' => 'Fechar', 'variant' => 'ghost', 'attrs' => ['data-modal-fechar' => true]]),
            component('button', ['label' => 'Editar OS', 'icon' => 'pencil', 'variant' => 'outline', 'href' => site_url('os'), 'attrs' => ['data-agenda-link' => 'urlEditar', 'hidden' => true]]),
            component('button', ['label' => 'Ver OS', 'icon' => 'eye', 'variant' => 'outline', 'href' => site_url('os'), 'attrs' => ['data-agenda-link' => 'url']]),
        ],
    ]) ?>
<?php } ?>
