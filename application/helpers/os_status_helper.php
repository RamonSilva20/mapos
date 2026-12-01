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

if (! defined('OS_ETAPAS_AJUDA')) {
    /** O que cada etapa faz, para a tela de status. */
    define('OS_ETAPAS_AJUDA', [
        'orcamento' => 'Ainda não aprovada. Conta em "Orçamentos" no painel e mostra o PIX na impressão térmica.',
        'aberta' => 'Aprovada, esperando a vez. Conta como em andamento no painel.',
        'em_andamento' => 'Em execução. Conta como em andamento no painel.',
        'aguardando' => 'Parada esperando algo (peça, cliente). Conta como em andamento e no card "Aguardando" do painel.',
        'finalizada' => 'Serviço pronto. A garantia começa a contar e a impressão térmica mostra o PIX.',
        'faturada' => 'Cobrada. A OS fica fechada para edição e a garantia conta.',
        'cancelada' => 'Desistência. Os produtos voltam ao estoque e a OS fica fechada.',
    ]);
}

if (! defined('OS_ETAPAS_ESSENCIAIS')) {
    /** Etapas que precisam de ao menos um status ativo (OS nova, fatura excluída, cancelamento). */
    define('OS_ETAPAS_ESSENCIAIS', ['aberta', 'finalizada', 'cancelada']);
}

if (! defined('OS_STATUS_INICIAL_RECUSADAS')) {
    /** Etapas que não servem para uma OS nova. */
    define('OS_STATUS_INICIAL_RECUSADAS', ['faturada', 'cancelada']);
}

if (! defined('OS_STATUS_FATURAR_RECUSADAS')) {
    /** Etapas que não servem para o status do Faturar. */
    define('OS_STATUS_FATURAR_RECUSADAS', ['orcamento', 'cancelada']);
}

if (! defined('OS_HISTORICO_ORIGENS')) {
    /** De onde veio cada mudança de status (os_historico.origem) e como a linha do tempo mostra. */
    define('OS_HISTORICO_ORIGENS', [
        'painel' => null,
        'api' => 'pelo aplicativo',
        'cliente' => 'pela área do cliente',
        'faturamento' => 'ao faturar',
        'fatura_excluida' => 'ao excluir a fatura',
    ]);
}

if (! defined('OS_STATUS_CORES')) {
    /** Variantes do pill-status que um status pode usar (DESIGN.md: nunca a cor de ação). */
    define('OS_STATUS_CORES', ['success', 'warning', 'danger', 'info', 'progress', 'neutral', 'azulescuro', 'roxo']);
}

if (! defined('OS_STATUS_CORES_ROTULOS')) {
    /** Nome de cada cor na tela de status. */
    define('OS_STATUS_CORES_ROTULOS', [
        'success' => 'Verde',
        'warning' => 'Amarelo',
        'danger' => 'Vermelho',
        'info' => 'Azul',
        'progress' => 'Violeta',
        'neutral' => 'Cinza',
        'azulescuro' => 'Azul-escuro',
        'roxo' => 'Roxo',
    ]);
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

        $registro = array_map(static fn ($l): object => osStatusNormalizar((object) $l), $linhas);
        usort($registro, static fn (object $a, object $b): int => [$a->ordem, $a->id] <=> [$b->ordem, $b->id]);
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

if (! defined('OS_STATUS_GRUPOS')) {
    // Grupos do filtro ?status= das OS e dos cards do painel (#3037), pelas
    // etapas: "andamento" (ainda com a oficina) e "orcamento" (esperando o
    // cliente aprovar).
    define('OS_STATUS_GRUPOS', [
        'andamento' => ['aberta', 'em_andamento', 'aguardando'],
        'orcamento' => ['orcamento'],
    ]);
}

if (! function_exists('osStatusFiltrar')) {
    /**
     * Filtro ?status= de uma consulta de OS: um grupo (andamento, orcamento:
     * pelas etapas), o id de um status ou o nome dele (links antigos, como
     * ?status=Aberto, continuam valendo).
     */
    function osStatusFiltrar(object $db, string $filtro): void
    {
        $etapas = OS_STATUS_GRUPOS[$filtro] ?? null;
        if ($etapas !== null) {
            $db->where_in('os.status_id', osStatusIdsDasEtapas(...$etapas) ?: [0]);
        } elseif (ctype_digit($filtro)) {
            $db->where('os.status_id', (int) $filtro);
        } else {
            $statusDoNome = osStatusPorNome($filtro);
            $db->where('os.status_id', $statusDoNome !== null ? $statusDoNome->id : 0);
        }
    }
}

if (! defined('OS_STATUS_CAMPOS')) {
    /** Colunas do status que as consultas de OS trazem junto (ver osStatusJuntar). */
    define('OS_STATUS_CAMPOS', 'os_status.nome AS status, os_status.etapa AS status_etapa, os_status.cor AS status_cor');
}

if (! function_exists('osStatusJuntar')) {
    /**
     * JOIN com os_status numa consulta que já tem a tabela os: a linha passa a
     * trazer status (nome), status_etapa e status_cor (OS_STATUS_CAMPOS).
     *
     *     $db->select('os.*, ' . OS_STATUS_CAMPOS)->from('os');
     *     osStatusJuntar($db);
     */
    function osStatusJuntar(object $db, string $tabelaOs = 'os'): void
    {
        $db->join('os_status', 'os_status.id = ' . $tabelaOs . '.status_id', 'left');
    }
}

if (! function_exists('osStatusDoBanco')) {
    /**
     * Lê os_status pela instância do CodeIgniter, na primeira vez que alguém
     * pede a lista (painel, área do cliente, API, cron). Fora do framework
     * (testes) ou antes da migration, null.
     *
     * @return list<object>|null
     */
    function osStatusDoBanco(): ?array
    {
        if (! function_exists('get_instance')) {
            return null;
        }
        $ci = get_instance();
        if (! is_object($ci) || ! isset($ci->db) || ! $ci->db->table_exists('os_status')) {
            return null;
        }

        return osStatusLerTabela($ci->db);
    }
}

if (! function_exists('osStatusLerTabela')) {
    /**
     * Lê os_status com SQL fixo, sem o query builder: a lista carrega sob
     * demanda, às vezes no meio de uma consulta que o chamador está montando
     * (where de cliente pendente). Com get(), esse where iria para a consulta
     * de os_status e sumiria da do chamador.
     *
     * @return list<object>
     */
    function osStatusLerTabela(object $db): array
    {
        return $db->query('SELECT * FROM ' . $db->protect_identifiers('os_status', true) . ' ORDER BY ordem, id')->result();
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
        static $tentouOBanco = false;

        $registro = osStatusRegistro();
        if ($registro !== null) {
            return $registro;
        }
        if (! $tentouOBanco) {
            $tentouOBanco = true;
            $linhas = osStatusDoBanco();
            if ($linhas !== null && $linhas !== []) {
                osStatusDefinir($linhas);

                return osStatusRegistro();
            }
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
     * @return array<int|string, string> id => nome (o select usa a chave como texto)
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

if (! function_exists('osStatusOpcoesDoFiltro')) {
    /**
     * Opções dos filtros de status (id => nome): todos, inclusive os inativos,
     * para achar OS antigas.
     *
     * @return array<int|string, string> id => nome
     */
    function osStatusOpcoesDoFiltro(): array
    {
        $opcoes = [];
        foreach (osStatusLista() as $s) {
            $opcoes[(string) $s->id] = $s->ativo ? $s->nome : $s->nome . ' (inativo)';
        }

        return $opcoes;
    }
}

if (! function_exists('osStatusInicialId')) {
    /**
     * Status de uma OS nova: a configuração os_status_inicial (id), se for um
     * status ativo fora das etapas faturada e cancelada; senão o primeiro
     * ativo da etapa aberta.
     */
    function osStatusInicialId($configurado = null): int
    {
        $s = osStatusPorId($configurado);
        if ($s !== null && $s->ativo && ! in_array($s->etapa, OS_STATUS_INICIAL_RECUSADAS, true)) {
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

if (! function_exists('osStatusFaturarId')) {
    /**
     * Status aplicado ao Faturar: a configuração os_status_faturar (id), se for
     * um status ativo fora das etapas cancelada e orcamento; senão o primeiro
     * ativo da etapa faturada (na v5, Faturado).
     */
    function osStatusFaturarId($configurado = null): int
    {
        $s = osStatusPorId($configurado);
        if ($s !== null && $s->ativo && ! in_array($s->etapa, OS_STATUS_FATURAR_RECUSADAS, true)) {
            return $s->id;
        }

        // Primeiro a etapa faturada; sem nenhum ativo nela, a finalizada.
        foreach (['faturada', 'finalizada'] as $etapa) {
            foreach (osStatusDasEtapas($etapa) as $s) {
                if ($s->ativo) {
                    return $s->id;
                }
            }
        }

        return osStatusInicialId();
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

if (! function_exists('osStatusUltimoAtivoDaEtapa')) {
    /**
     * O status é o único ativo de uma etapa essencial (aberta, finalizada,
     * cancelada): desativá-lo, excluí-lo ou mudar a etapa dele deixaria a
     * etapa vazia.
     */
    function osStatusUltimoAtivoDaEtapa(object $status): bool
    {
        if (! $status->ativo || ! in_array($status->etapa, OS_ETAPAS_ESSENCIAIS, true)) {
            return false;
        }
        foreach (osStatusDasEtapas($status->etapa) as $s) {
            if ($s->ativo && $s->id !== $status->id) {
                return false;
            }
        }

        return true;
    }
}

if (! function_exists('osStatusValidar')) {
    /**
     * Erros (por campo) ao salvar um status. $dados tem nome, etapa, cor e
     * ativo; $atual é o status editado (null ao cadastrar), $osNoStatus
     * quantas OS estão nele, $inicial e $faturar os ids configurados.
     *
     * @param  array{nome: string, etapa: string, cor: string, ativo: bool}  $dados
     * @return array<string, string>
     */
    function osStatusValidar(array $dados, ?object $atual, int $osNoStatus, int $inicial, int $faturar): array
    {
        $erros = [];
        $nome = trim($dados['nome']);

        if ($nome === '') {
            $erros['nome'] = 'Informe o nome do status.';
        } elseif (mb_strlen($nome) > 45) {
            $erros['nome'] = 'Use até 45 caracteres.';
        } else {
            foreach (osStatusLista() as $s) {
                if ($s->id !== ($atual->id ?? null) && mb_strtolower($s->nome) === mb_strtolower($nome)) {
                    $erros['nome'] = 'Já existe um status com esse nome.';
                    break;
                }
            }
        }

        if (! array_key_exists($dados['etapa'], OS_ETAPAS)) {
            $erros['etapa'] = 'Escolha uma etapa da lista.';
        }
        if (! in_array($dados['cor'], OS_STATUS_CORES, true)) {
            $erros['cor'] = 'Escolha uma cor da lista.';
        }

        if ($atual === null || isset($erros['etapa'])) {
            return $erros;
        }

        $mudouEtapa = $dados['etapa'] !== $atual->etapa;
        if ($mudouEtapa && $osNoStatus > 0) {
            $erros['etapa'] = ($osNoStatus === 1 ? 'Uma OS está' : "{$osNoStatus} OS estão") . ' neste status, e a etapa decide as regras delas. Para mudar, crie um status na outra etapa e passe as OS para ele.';
        } elseif ($atual->id === $inicial && in_array($dados['etapa'], OS_STATUS_INICIAL_RECUSADAS, true)) {
            $erros['etapa'] = 'É o status de uma OS nova: não pode ser das etapas faturada ou cancelada.';
        } elseif ($atual->id === $faturar && in_array($dados['etapa'], OS_STATUS_FATURAR_RECUSADAS, true)) {
            $erros['etapa'] = 'É o status do Faturar: não pode ser das etapas orçamento ou cancelada.';
        } elseif ($mudouEtapa && osStatusUltimoAtivoDaEtapa($atual)) {
            $erros['etapa'] = 'É o único status ativo da etapa ' . mb_strtolower(OS_ETAPAS[$atual->etapa]) . '. Cadastre ou ative outro nela antes.';
        }

        if (! $dados['ativo']) {
            if ($atual->id === $inicial || $atual->id === $faturar) {
                $erros['ativo'] = 'É o status ' . ($atual->id === $inicial ? 'de uma OS nova' : 'do Faturar') . '. Escolha outro nas regras antes de desativar.';
            } elseif (osStatusUltimoAtivoDaEtapa($atual)) {
                $erros['ativo'] = 'É o único status ativo da etapa ' . mb_strtolower(OS_ETAPAS[$atual->etapa]) . '. Cadastre ou ative outro nela antes.';
            }
        }

        return $erros;
    }
}

if (! function_exists('osStatusMotivoParaNaoExcluir')) {
    /** Por que o status não pode ser excluído, ou null se pode. */
    function osStatusMotivoParaNaoExcluir(object $status, int $osNoStatus, int $noHistorico, int $inicial, int $faturar): ?string
    {
        if ($status->id === $inicial || $status->id === $faturar) {
            return 'É o status ' . ($status->id === $inicial ? 'de uma OS nova' : 'do Faturar') . '. Escolha outro nas regras antes.';
        }
        if ($osNoStatus > 0) {
            return ($osNoStatus === 1 ? 'Uma OS está' : "{$osNoStatus} OS estão") . ' neste status. Passe as OS para outro status ou desative este.';
        }
        if ($noHistorico > 0) {
            return 'O status aparece no histórico de OS. Desative-o para tirá-lo das listas sem perder o histórico.';
        }
        if (osStatusUltimoAtivoDaEtapa($status)) {
            return 'É o único status ativo da etapa ' . mb_strtolower(OS_ETAPAS[$status->etapa]) . '. Cadastre ou ative outro nela antes.';
        }

        return null;
    }
}

if (! function_exists('osStatusValidarRegras')) {
    /**
     * Erros das regras: status de uma OS nova e status do Faturar (ids).
     *
     * @return array<string, string>
     */
    function osStatusValidarRegras($inicial, $faturar): array
    {
        $erros = [];
        $s = osStatusPorId($inicial);
        if ($s === null || ! $s->ativo || in_array($s->etapa, OS_STATUS_INICIAL_RECUSADAS, true)) {
            $erros['os_status_inicial'] = 'Escolha um status ativo, fora das etapas faturada e cancelada.';
        }
        $s = osStatusPorId($faturar);
        if ($s === null || ! $s->ativo || in_array($s->etapa, OS_STATUS_FATURAR_RECUSADAS, true)) {
            $erros['os_status_faturar'] = 'Escolha um status ativo, fora das etapas orçamento e cancelada.';
        }

        return $erros;
    }
}

if (! function_exists('osStatusOpcoesDaRegra')) {
    /**
     * Opções do select de uma regra: ativos fora das etapas recusadas.
     *
     * @param  list<string>  $recusadas
     * @return array<int, string>
     */
    function osStatusOpcoesDaRegra(array $recusadas): array
    {
        $opcoes = [];
        foreach (osStatusAtivos() as $s) {
            if (! in_array($s->etapa, $recusadas, true)) {
                $opcoes[$s->id] = $s->nome . ' (' . OS_ETAPAS[$s->etapa] . ')';
            }
        }

        return $opcoes;
    }
}

if (! defined('OS_STATUS_AUDITORIA_LIMITE')) {
    /** Tamanho de logs.tarefa (VARCHAR(100)): o MySQL corta em silêncio o que passar disso. */
    define('OS_STATUS_AUDITORIA_LIMITE', 100);
}

if (! function_exists('osStatusAuditoriaTexto')) {
    /**
     * Texto de um registro da Auditoria que cabe em logs.tarefa. O principal
     * (o que mudou, o id, o valor novo) fica sempre inteiro; o acessório é só
     * contexto (o nome do status) e entra inteiro se couber, cortado com "…" se
     * sobrar espaço útil, e some se não sobrar. Um principal acima do limite
     * (não acontece com dados validados) é cortado no fim, para nunca chegar
     * ao banco maior que a coluna.
     */
    function osStatusAuditoriaTexto(string $principal, string $acessorio = ''): string
    {
        $sobra = OS_STATUS_AUDITORIA_LIMITE - mb_strlen($principal);

        if ($sobra < 0) {
            return mb_substr($principal, 0, OS_STATUS_AUDITORIA_LIMITE - 1) . '…';
        }
        if (mb_strlen($acessorio) <= $sobra) {
            return $principal . $acessorio;
        }

        return $sobra >= 10 ? $principal . mb_substr($acessorio, 0, $sobra - 1) . '…' : $principal;
    }
}

if (! function_exists('osStatusAoDesfaturar')) {
    /**
     * Status de uma OS quando a fatura dela é excluída. Se a última mudança
     * de status foi a do Faturar e a OS continua no status que ele aplicou,
     * volta ao status de antes; senão fica onde está. Em nenhum caso fica numa
     * etapa faturada (sem fatura): aí vai para o primeiro status ativo da etapa
     * finalizada, como na v5.
     *
     * @param  object|null  $ultima  última linha de os_historico da OS (origem, status_anterior_id, status_novo_id)
     */
    function osStatusAoDesfaturar(int $statusAtual, ?object $ultima): int
    {
        $destino = $statusAtual;
        if ($ultima !== null && ($ultima->origem ?? null) === 'faturamento'
            && (int) $ultima->status_novo_id === $statusAtual && $ultima->status_anterior_id !== null
            && osStatusPorId($ultima->status_anterior_id) !== null) {
            $destino = (int) $ultima->status_anterior_id;
        }

        if (osStatusPorId($destino)?->etapa !== 'faturada') {
            return $destino;
        }
        foreach (osStatusDasEtapas('finalizada') as $s) {
            if ($s->ativo) {
                return $s->id;
            }
        }

        return osStatusInicialId();
    }
}
