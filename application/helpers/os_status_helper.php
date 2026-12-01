<?php

/**
 * Status da OS configuráveis: cada status (tabela os_status) pertence a uma
 * etapa fixa, e é a etapa, nunca o nome, que decide as regras do sistema
 * (OS fechada, estoque, garantia, painel, área do cliente).
 *
 * As consultas de OS fazem o JOIN com os_status (Os_model::juntarStatus) e
 * trazem status (nome), status_etapa e status_cor na própria linha; as regras
 * daqui leem a etapa da linha. O registro (osStatusDefinir) só serve para
 * montar listas (selects, filtros, painel) e para mostrar a cor de um nome
 * solto (histórico, painel); sem ele carregado vale a lista padrão da v5,
 * para que as funções puras sejam testáveis sem banco.
 */
if (! defined('OS_ETAPAS')) {
    /** Etapas, na ordem do fluxo de uma OS: chave => rótulo. */
    define('OS_ETAPAS', [
        'orcamento' => 'Orçamento',
        'aberta' => 'Aberta',
        'em_andamento' => 'Em andamento',
        'aguardando' => 'Aguardando',
        'finalizada' => 'Finalizada',
        'faturada' => 'Faturada',
        'cancelada' => 'Cancelada',
    ]);
}

if (! defined('OS_STATUS_CORES')) {
    /** Variantes do pill-status que um status pode usar (DESIGN.md: nunca a cor de ação). */
    define('OS_STATUS_CORES', ['success', 'warning', 'danger', 'info', 'progress', 'neutral', 'azulescuro', 'roxo']);
}

if (! defined('OS_STATUS_PADRAO')) {
    /**
     * Os status da v5 (ids da migration create_os_status, na mesma ordem).
     * Só a reserva para quando o registro não foi carregado (testes); o
     * sistema lê a tabela os_status.
     */
    define('OS_STATUS_PADRAO', [
        ['id' => 1, 'nome' => 'Orçamento', 'etapa' => 'orcamento', 'cor' => 'neutral'],
        ['id' => 2, 'nome' => 'Negociação', 'etapa' => 'orcamento', 'cor' => 'warning'],
        ['id' => 3, 'nome' => 'Aberto', 'etapa' => 'aberta', 'cor' => 'success'],
        ['id' => 4, 'nome' => 'Aprovado', 'etapa' => 'aberta', 'cor' => 'info'],
        ['id' => 5, 'nome' => 'Em Andamento', 'etapa' => 'em_andamento', 'cor' => 'progress'],
        ['id' => 6, 'nome' => 'Aguardando Peças', 'etapa' => 'aguardando', 'cor' => 'warning'],
        ['id' => 7, 'nome' => 'Finalizado', 'etapa' => 'finalizada', 'cor' => 'azulescuro'],
        ['id' => 8, 'nome' => 'Faturado', 'etapa' => 'faturada', 'cor' => 'roxo'],
        ['id' => 9, 'nome' => 'Cancelado', 'etapa' => 'cancelada', 'cor' => 'danger'],
    ]);
}

if (! function_exists('osStatusRegistro')) {
    /**
     * Lista carregada nesta requisição (null = ainda não carregada).
     *
     * @internal Use osStatusDefinir() e osStatusLista().
     */
    function &osStatusRegistro(): ?array
    {
        static $lista = null;

        return $lista;
    }
}

if (! function_exists('osStatusDefinir')) {
    /**
     * Carrega a lista da tabela os_status (Os_status_model::todos()), na ordem.
     * null volta para a lista padrão.
     *
     * @param  list<object|array<string, mixed>>|null  $linhas
     */
    function osStatusDefinir(?array $linhas): void
    {
        $registro = &osStatusRegistro();
        if ($linhas === null) {
            $registro = null;

            return;
        }

        $registro = array_map(static fn ($l): object => osStatusNormalizar((object) $l), array_values($linhas));
    }
}

if (! function_exists('osStatusNormalizar')) {
    function osStatusNormalizar(object $l): object
    {
        $etapa = (string) ($l->etapa ?? 'aberta');
        $cor = (string) ($l->cor ?? 'neutral');

        return (object) [
            'id' => (int) ($l->id ?? 0),
            'nome' => (string) ($l->nome ?? ''),
            'etapa' => array_key_exists($etapa, OS_ETAPAS) ? $etapa : 'aberta',
            'cor' => in_array($cor, OS_STATUS_CORES, true) ? $cor : 'neutral',
            'ordem' => (int) ($l->ordem ?? 0),
            'listar' => (int) ($l->listar ?? 1) === 1,
            'ativo' => (int) ($l->ativo ?? 1) === 1,
        ];
    }
}

if (! function_exists('osStatusLista')) {
    /**
     * Todos os status (ativos e inativos), na ordem configurada.
     *
     * @return list<object{id: int, nome: string, etapa: string, cor: string, ordem: int, listar: bool, ativo: bool}>
     */
    function osStatusLista(): array
    {
        $registro = osStatusRegistro();
        if ($registro !== null) {
            return $registro;
        }

        return array_map(static fn (array $s, int $i): object => osStatusNormalizar((object) ($s + ['ordem' => $i + 1])), OS_STATUS_PADRAO, array_keys(OS_STATUS_PADRAO));
    }
}

if (! function_exists('osStatusAtivos')) {
    /** @return list<object> */
    function osStatusAtivos(): array
    {
        return array_values(array_filter(osStatusLista(), static fn (object $s): bool => $s->ativo));
    }
}

if (! function_exists('osStatusPorId')) {
    function osStatusPorId($id): ?object
    {
        foreach (osStatusLista() as $s) {
            if ($s->id === (int) $id) {
                return $s;
            }
        }

        return null;
    }
}

if (! function_exists('osStatusPorNome')) {
    function osStatusPorNome(?string $nome): ?object
    {
        $nome = trim((string) $nome);
        foreach (osStatusLista() as $s) {
            if ($s->nome === $nome) {
                return $s;
            }
        }

        return null;
    }
}

if (! function_exists('osStatusDasEtapas')) {
    /**
     * Status (ativos e inativos) de uma ou mais etapas, na ordem.
     *
     * @return list<object>
     */
    function osStatusDasEtapas(string ...$etapas): array
    {
        return array_values(array_filter(osStatusLista(), static fn (object $s): bool => in_array($s->etapa, $etapas, true)));
    }
}

if (! function_exists('osStatusIdsDasEtapas')) {
    /** @return list<int> */
    function osStatusIdsDasEtapas(string ...$etapas): array
    {
        return array_map(static fn (object $s): int => $s->id, osStatusDasEtapas(...$etapas));
    }
}

if (! function_exists('osStatusOpcoes')) {
    /**
     * Opções do select de status (id => nome): os ativos, na ordem, mais o
     * status atual da OS mesmo se estiver inativo (para não sumir da tela).
     *
     * @return array<string, string>
     */
    function osStatusOpcoes($atual = null): array
    {
        $opcoes = [];
        foreach (osStatusLista() as $s) {
            if ($s->ativo || ($atual !== null && $s->id === (int) $atual)) {
                $opcoes[(string) $s->id] = $s->nome;
            }
        }

        return $opcoes;
    }
}

if (! function_exists('osStatusInicialId')) {
    /**
     * Status de uma OS nova: a configuração os_status_inicial (id), se for um
     * status ativo; senão o primeiro ativo da etapa aberta.
     */
    function osStatusInicialId($configurado = null): int
    {
        $s = osStatusPorId($configurado);
        if ($s !== null && $s->ativo) {
            return $s->id;
        }

        foreach (osStatusDasEtapas('aberta') as $s) {
            if ($s->ativo) {
                return $s->id;
            }
        }

        return osStatusAtivos()[0]->id ?? 0;
    }
}

if (! function_exists('osEtapa')) {
    /**
     * Etapa de uma OS: a da linha (status_etapa, do JOIN com os_status). Sem
     * ela, pelo status_id ou pelo nome no registro (funções puras, testes).
     */
    function osEtapa(object $os): ?string
    {
        if (isset($os->status_etapa) && is_string($os->status_etapa) && $os->status_etapa !== '') {
            return $os->status_etapa;
        }
        if (isset($os->status_id)) {
            return osStatusPorId($os->status_id)?->etapa;
        }

        return osStatusPorNome($os->status ?? null)?->etapa;
    }
}

if (! function_exists('osEtapaFechada')) {
    /** Etapa em que a OS não é mais editável sem a configuração control_editos. */
    function osEtapaFechada(?string $etapa): bool
    {
        return in_array($etapa, ['faturada', 'cancelada'], true);
    }
}

if (! function_exists('osFechada')) {
    /** OS faturada (coluna faturado) ou num status das etapas faturada/cancelada. */
    function osFechada(object $os): bool
    {
        return (int) ($os->faturado ?? 0) === 1 || osEtapaFechada(osEtapa($os));
    }
}

if (! function_exists('osCancelada')) {
    function osCancelada(object $os): bool
    {
        return osEtapa($os) === 'cancelada';
    }
}

if (! function_exists('osGarantiaConta')) {
    /** A garantia corre: OS finalizada, faturada (etapa) ou com a fatura lançada. */
    function osGarantiaConta(object $os): bool
    {
        return (int) ($os->faturado ?? 0) === 1 || in_array(osEtapa($os), ['finalizada', 'faturada'], true);
    }
}

if (! function_exists('osEmAndamentoParaOCliente')) {
    /** "Em andamento" da área do cliente: tudo que não terminou (como na v5, conta orçamentos). */
    function osEmAndamentoParaOCliente(?string $etapa): bool
    {
        return ! in_array($etapa, ['finalizada', 'faturada', 'cancelada'], true);
    }
}

if (! function_exists('osMudancaDeEstoque')) {
    /**
     * Movimento de estoque numa troca de status: '+' ao entrar na etapa
     * cancelada (devolve), '-' ao sair dela (debita de novo), null sem efeito.
     */
    function osMudancaDeEstoque(?string $etapaAntes, ?string $etapaDepois): ?string
    {
        if ($etapaDepois === 'cancelada' && $etapaAntes !== 'cancelada') {
            return '+';
        }
        if ($etapaAntes === 'cancelada' && $etapaDepois !== 'cancelada') {
            return '-';
        }

        return null;
    }
}
