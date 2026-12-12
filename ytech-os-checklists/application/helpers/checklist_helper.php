<?php

/**
 * Regras dos checklists técnicos (Ytech-OS), em funções puras para serem
 * testadas sem banco nem sessão (tests/Unit/ChecklistHelperTest.php).
 *
 * Modelo de dados: o administrador monta modelos (checklist_models) com
 * itens (checklist_items). Ao iniciar um checklist numa OS, o modelo e os
 * itens daquele momento são copiados para os_checklist.snapshot (JSON) e é
 * só ele que a tela, a impressão e as respostas usam. Alterar o modelo depois
 * nunca muda um checklist já iniciado.
 */
if (! defined('CHECKLIST_ETAPAS')) {
    define('CHECKLIST_ETAPAS', [
        'entrada' => 'Entrada',
        'diagnostico' => 'Diagnóstico',
        'saida' => 'Saída',
    ]);
}

if (! defined('CHECKLIST_ETAPAS_DO_MODELO')) {
    // O modelo pode servir a uma etapa só ou a qualquer uma.
    define('CHECKLIST_ETAPAS_DO_MODELO', ['qualquer' => 'Qualquer etapa'] + CHECKLIST_ETAPAS);
}

if (! defined('CHECKLIST_TIPOS')) {
    // 'boolean' é o nome do banco antigo para Sim/Não; foi mantido para a importação.
    define('CHECKLIST_TIPOS', [
        'conformidade' => 'Conforme / Não conforme / Não testado / Não aplicável',
        'boolean' => 'Sim ou não',
        'texto' => 'Texto livre',
        'numero' => 'Número',
        'selecao_unica' => 'Escolher uma opção',
        'selecao_multipla' => 'Escolher várias opções',
    ]);
}

if (! defined('CHECKLIST_CONFORMIDADE')) {
    define('CHECKLIST_CONFORMIDADE', [
        'conforme' => 'Conforme',
        'nao_conforme' => 'Não conforme',
        'nao_testado' => 'Não testado',
        'nao_aplicavel' => 'Não aplicável',
    ]);
}

if (! defined('CHECKLIST_LIMITES')) {
    define('CHECKLIST_LIMITES', [
        'itens' => 200,
        'opcoes' => 30,
        'texto' => 2000,
        'observacao' => 1000,
        'fotosPorLocal' => 8, // por pergunta, e para as fotos gerais do checklist
        'fotosTotal' => 40,
        'fotoLado' => 1600, // maior lado, em pixels, depois do envio
    ]);
}

if (! function_exists('checklistEtapaRotulo')) {
    function checklistEtapaRotulo(string $etapa): string
    {
        // Registros do sistema antigo não guardavam a etapa; ela não é inventada.
        if ($etapa === 'nao_informada') {
            return 'Etapa não informada (sistema antigo)';
        }

        return CHECKLIST_ETAPAS_DO_MODELO[$etapa] ?? $etapa;
    }
}

if (! function_exists('checklistOpcoes')) {
    /**
     * Opções de uma pergunta de seleção: uma por linha. Linhas vazias e
     * repetidas saem.
     *
     * @return list<string>
     */
    function checklistOpcoes(?string $texto): array
    {
        $opcoes = [];
        foreach (preg_split('/\R/u', (string) $texto) ?: [] as $linha) {
            $linha = trim($linha);
            if ($linha !== '' && ! in_array($linha, $opcoes, true)) {
                $opcoes[] = $linha;
            }
        }

        return $opcoes;
    }
}

if (! function_exists('checklistItensDoPost')) {
    /**
     * Normaliza e valida os itens enviados pelo formulário do modelo
     * (itens[n][nome|tipo|opcoes|grupo|ordem|obrigatorio|visivelCliente|id]).
     *
     * A ordem final vem do campo "ordem" (empates ficam na posição da tela) e
     * é renumerada de 1 em diante.
     *
     * @return array{itens: list<array<string, mixed>>, erros: array<int|string, array<string, string>|string>}
     *                                                                                                          erros por linha (posição no POST) e campo; '_geral' para erro do conjunto
     */
    function checklistItensDoPost($entrada): array
    {
        $erros = [];
        $itens = [];

        if (! is_array($entrada)) {
            return ['itens' => [], 'erros' => ['_geral' => 'Adicione pelo menos uma pergunta ao modelo.']];
        }

        $posicao = 0;
        foreach ($entrada as $chave => $linha) {
            if (! is_array($linha)) {
                continue;
            }

            $nome = trim((string) ($linha['nome'] ?? ''));
            $tipo = (string) ($linha['tipo'] ?? '');
            $opcoesTexto = (string) ($linha['opcoes'] ?? '');
            $grupo = trim((string) ($linha['grupo'] ?? ''));

            // Linha totalmente vazia (o modelo da tela sempre manda uma): ignorada.
            if ($nome === '' && $opcoesTexto === '' && $grupo === '') {
                continue;
            }

            $problemas = [];

            if ($nome === '') {
                $problemas['nome'] = 'Escreva a pergunta.';
            } elseif (mb_strlen($nome) > 255) {
                $problemas['nome'] = 'Use até 255 caracteres.';
            }

            if (! isset(CHECKLIST_TIPOS[$tipo])) {
                $problemas['tipo'] = 'Escolha o tipo de resposta.';
            }

            if (mb_strlen($grupo) > 100) {
                $problemas['grupo'] = 'Use até 100 caracteres.';
            }

            $opcoes = [];
            if (in_array($tipo, ['selecao_unica', 'selecao_multipla'], true)) {
                $opcoes = checklistOpcoes($opcoesTexto);
                if (count($opcoes) < 2) {
                    $problemas['opcoes'] = 'Informe pelo menos duas opções, uma por linha.';
                } elseif (count($opcoes) > CHECKLIST_LIMITES['opcoes']) {
                    $problemas['opcoes'] = 'Use até ' . CHECKLIST_LIMITES['opcoes'] . ' opções.';
                } else {
                    foreach ($opcoes as $opcao) {
                        if (mb_strlen($opcao) > 100) {
                            $problemas['opcoes'] = 'Cada opção pode ter até 100 caracteres.';
                            break;
                        }
                    }
                }
            }

            if ($problemas !== []) {
                $erros[$posicao] = $problemas;
            }

            $id = isset($linha['id']) && ctype_digit((string) $linha['id']) ? (int) $linha['id'] : null;

            $itens[] = [
                'posicao' => $posicao,
                'id' => $id !== null && $id > 0 ? $id : null,
                'nome' => $nome,
                'tipo' => $tipo,
                'opcoes' => $opcoes,
                'grupo' => $grupo === '' ? null : $grupo,
                'obrigatorio' => ! empty($linha['obrigatorio']),
                'visivelCliente' => array_key_exists('visivelCliente', $linha) ? ! empty($linha['visivelCliente']) : true,
                'permiteFoto' => ! empty($linha['permiteFoto']),
                'ordemInformada' => isset($linha['ordem']) && is_numeric($linha['ordem']) ? (int) $linha['ordem'] : PHP_INT_MAX,
            ];
            $posicao++;
        }

        if ($itens === []) {
            $erros['_geral'] = 'Adicione pelo menos uma pergunta ao modelo.';
        } elseif (count($itens) > CHECKLIST_LIMITES['itens']) {
            $erros['_geral'] = 'Um modelo pode ter até ' . CHECKLIST_LIMITES['itens'] . ' perguntas.';
        }

        usort($itens, static fn (array $a, array $b) => [$a['ordemInformada'], $a['posicao']] <=> [$b['ordemInformada'], $b['posicao']]);

        foreach ($itens as $indice => &$item) {
            $item['ordem'] = $indice + 1;
            unset($item['ordemInformada']);
        }
        unset($item);

        return ['itens' => $itens, 'erros' => $erros];
    }
}

if (! function_exists('checklistSnapshot')) {
    /**
     * Cópia do modelo e das perguntas, gravada em os_checklist.snapshot.
     *
     * @param  array<string, mixed>        $modelo  idChecklist, nomeModelo, etapa, tipoEquipamento, versao, descricao
     * @param  list<array<string, mixed>>  $itens   linhas de checklist_items (idItem, nomeItem, tipoResposta, ...)
     * @return array{modelo: array<string, mixed>, itens: list<array<string, mixed>>}
     */
    function checklistSnapshot(array $modelo, array $itens): array
    {
        $copia = [];
        foreach ($itens as $item) {
            $copia[] = [
                'id' => (int) $item['idItem'],
                'nome' => (string) $item['nomeItem'],
                'tipo' => (string) $item['tipoResposta'],
                'opcoes' => checklistOpcoes($item['opcoesResposta'] ?? ''),
                'obrigatorio' => (bool) $item['obrigatorio'],
                'ordem' => (int) $item['ordem'],
                'grupo' => ($item['grupo'] ?? '') !== '' ? (string) $item['grupo'] : null,
                'visivelCliente' => (bool) ($item['visivelCliente'] ?? true),
                'permiteFoto' => (bool) ($item['permiteFoto'] ?? false),
            ];
        }

        usort($copia, static fn (array $a, array $b) => [$a['ordem'], $a['id']] <=> [$b['ordem'], $b['id']]);

        return [
            'modelo' => [
                'id' => (int) $modelo['idChecklist'],
                'nome' => (string) $modelo['nomeModelo'],
                'etapa' => (string) ($modelo['etapa'] ?? 'qualquer'),
                'categoria' => ($modelo['tipoEquipamento'] ?? '') !== '' ? (string) $modelo['tipoEquipamento'] : null,
                'versao' => (int) ($modelo['versao'] ?? 1),
                'descricao' => ($modelo['descricao'] ?? '') !== '' ? (string) $modelo['descricao'] : null,
            ],
            'itens' => $copia,
        ];
    }
}

if (! function_exists('checklistSnapshotDecodificar')) {
    /**
     * @return array{modelo: array<string, mixed>, itens: list<array<string, mixed>>}|null
     */
    function checklistSnapshotDecodificar(?string $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }

        $dados = json_decode($json, true);
        if (! is_array($dados) || ! isset($dados['modelo'], $dados['itens']) || ! is_array($dados['itens'])) {
            return null;
        }

        return $dados;
    }
}

if (! function_exists('checklistNumeroNormalizado')) {
    /**
     * "12", "12,5" e "1.234,56" viram "12", "12.5" e "1234.56". Devolve null
     * para o que não é número.
     */
    function checklistNumeroNormalizado(string $valor): ?string
    {
        $valor = str_replace([' ', "\u{00A0}"], '', trim($valor));
        if ($valor === '' || strlen($valor) > 20) {
            return null;
        }

        if (str_contains($valor, ',')) {
            $valor = str_replace('.', '', $valor);
            $valor = str_replace(',', '.', $valor);
        }

        if (! preg_match('/^-?\d+(\.\d+)?$/', $valor)) {
            return null;
        }

        return $valor;
    }
}

if (! function_exists('checklistRespostasDoPost')) {
    /**
     * Valida as respostas do POST (resp[idItem], obs[idItem]) contra as
     * perguntas do snapshot. Só entram as perguntas do snapshot: qualquer
     * outro idItem enviado é ignorado.
     *
     * - Valor inválido é erro sempre (rascunho ou conclusão).
     * - Pergunta obrigatória sem resposta só é erro ao concluir.
     *
     * A observação de uma pergunta é interna por padrão: só vai para a via do
     * cliente se o técnico marcou isso ($observacoesCliente[idItem]).
     *
     * @param  list<array<string, mixed>>  $itens
     * @return array{respostas: array<int, array{resposta: string, observacao: string|null, observacaoCliente: bool}>, erros: array<int, string>}
     */
    function checklistRespostasDoPost(array $itens, $respostas, $observacoes, bool $concluir, $observacoesCliente = []): array
    {
        $respostas = is_array($respostas) ? $respostas : [];
        $observacoes = is_array($observacoes) ? $observacoes : [];
        $observacoesCliente = is_array($observacoesCliente) ? $observacoesCliente : [];
        $salvar = [];
        $erros = [];

        foreach ($itens as $item) {
            $id = (int) $item['id'];
            $bruto = $respostas[$id] ?? null;
            $obs = isset($observacoes[$id]) && is_string($observacoes[$id]) ? trim($observacoes[$id]) : '';

            if ($obs !== '' && mb_strlen($obs) > CHECKLIST_LIMITES['observacao']) {
                $erros[$id] = 'A observação pode ter até ' . CHECKLIST_LIMITES['observacao'] . ' caracteres.';

                continue;
            }

            [$valor, $erro] = checklistValorDaResposta($item, $bruto);

            if ($erro !== null) {
                $erros[$id] = $erro;

                continue;
            }

            if ($valor === '' && ! empty($item['obrigatorio']) && $concluir) {
                $erros[$id] = 'Esta pergunta é obrigatória.';

                continue;
            }

            if ($valor !== '' || $obs !== '') {
                $salvar[$id] = [
                    'resposta' => $valor,
                    'observacao' => $obs === '' ? null : $obs,
                    // Sem texto não há o que mostrar ao cliente.
                    'observacaoCliente' => $obs !== '' && ! empty($observacoesCliente[$id]),
                ];
            }
        }

        return ['respostas' => $salvar, 'erros' => $erros];
    }
}

if (! function_exists('checklistValorDaResposta')) {
    /**
     * @param  array<string, mixed>  $item
     * @return array{0: string, 1: string|null}  valor para gravar ('' = sem resposta) e a mensagem de erro
     */
    function checklistValorDaResposta(array $item, $bruto): array
    {
        $tipo = (string) $item['tipo'];
        $opcoes = $item['opcoes'] ?? [];

        if ($tipo === 'selecao_multipla') {
            $marcadas = is_array($bruto) ? array_values(array_filter($bruto, 'is_string')) : [];
            if ($marcadas === []) {
                return ['', null];
            }
            if (array_diff($marcadas, $opcoes) !== []) {
                return ['', 'Escolha apenas entre as opções listadas.'];
            }
            // Na ordem das opções do modelo, sem repetição.
            $ordenadas = array_values(array_intersect($opcoes, $marcadas));

            return [json_encode($ordenadas, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), null];
        }

        if (! is_string($bruto)) {
            return ['', $bruto === null ? null : 'Resposta inválida.'];
        }

        $valor = trim($bruto);
        if ($valor === '') {
            return ['', null];
        }

        switch ($tipo) {
            case 'conformidade':
                return isset(CHECKLIST_CONFORMIDADE[$valor]) ? [$valor, null] : ['', 'Escolha uma das opções.'];
            case 'boolean':
                return in_array($valor, ['sim', 'nao'], true) ? [$valor, null] : ['', 'Escolha Sim ou Não.'];
            case 'numero':
                $numero = checklistNumeroNormalizado($valor);

                return $numero !== null ? [$numero, null] : ['', 'Informe um número, como 12 ou 12,5.'];
            case 'selecao_unica':
                return in_array($valor, $opcoes, true) ? [$valor, null] : ['', 'Escolha uma das opções listadas.'];
            case 'texto':
                return mb_strlen($valor) <= CHECKLIST_LIMITES['texto'] ? [$valor, null] : ['', 'Use até ' . CHECKLIST_LIMITES['texto'] . ' caracteres.'];
        }

        return ['', 'Tipo de pergunta desconhecido.'];
    }
}

if (! function_exists('checklistRotuloDaResposta')) {
    /**
     * Texto legível da resposta gravada, para a tela e a impressão.
     *
     * @param  array<string, mixed>  $item
     */
    function checklistRotuloDaResposta(array $item, ?string $resposta): string
    {
        if ($resposta === null || $resposta === '') {
            return '';
        }

        switch ($item['tipo']) {
            case 'conformidade':
                return CHECKLIST_CONFORMIDADE[$resposta] ?? $resposta;
            case 'boolean':
                return $resposta === 'sim' ? 'Sim' : ($resposta === 'nao' ? 'Não' : $resposta);
            case 'selecao_multipla':
                $lista = json_decode($resposta, true);

                return is_array($lista) ? implode(', ', array_filter($lista, 'is_string')) : $resposta;
        }

        return $resposta;
    }
}

if (! function_exists('checklistResumo')) {
    /**
     * Totais para o cabeçalho do preenchimento.
     *
     * @param  list<array<string, mixed>>        $itens
     * @param  array<int, array<string, mixed>>  $respostas  por idItem, cada uma com a chave 'resposta'
     * @return array{total: int, respondidas: int, obrigatoriasPendentes: int, conformidade: array<string, int>}
     */
    function checklistResumo(array $itens, array $respostas): array
    {
        $conformidade = array_fill_keys(array_keys(CHECKLIST_CONFORMIDADE), 0);
        $respondidas = 0;
        $pendentes = 0;

        foreach ($itens as $item) {
            $id = (int) $item['id'];
            $valor = (string) ($respostas[$id]['resposta'] ?? '');

            if ($valor === '') {
                if (! empty($item['obrigatorio'])) {
                    $pendentes++;
                }

                continue;
            }

            $respondidas++;
            if ($item['tipo'] === 'conformidade' && isset($conformidade[$valor])) {
                $conformidade[$valor]++;
            }
        }

        return [
            'total' => count($itens),
            'respondidas' => $respondidas,
            'obrigatoriasPendentes' => $pendentes,
            'conformidade' => $conformidade,
        ];
    }
}

if (! function_exists('checklistItensDoCliente')) {
    /**
     * Perguntas que a via do cliente mostra: o que o administrador marcou
     * como visível ao cliente. Observações internas nunca saem nessa via.
     *
     * @param  list<array<string, mixed>>  $itens
     * @return list<array<string, mixed>>
     */
    function checklistItensDoCliente(array $itens): array
    {
        return array_values(array_filter($itens, static fn (array $item) => ! empty($item['visivelCliente'])));
    }
}

if (! function_exists('checklistAgruparPorGrupo')) {
    /**
     * Perguntas na ordem, agrupadas pelo nome do grupo (sem grupo = '').
     *
     * @param  list<array<string, mixed>>  $itens
     * @return array<string, list<array<string, mixed>>>
     */
    function checklistAgruparPorGrupo(array $itens): array
    {
        $grupos = [];
        foreach ($itens as $item) {
            $grupos[(string) ($item['grupo'] ?? '')][] = $item;
        }

        return $grupos;
    }
}

if (! function_exists('checklistMarcadas')) {
    /**
     * Opções marcadas de uma pergunta de seleção múltipla, venha a resposta do
     * banco (JSON) ou do POST (lista).
     *
     * @param  string|list<string>|null  $resposta
     * @return list<string>
     */
    function checklistMarcadas($resposta): array
    {
        if (is_array($resposta)) {
            return array_values(array_filter($resposta, 'is_string'));
        }

        $lista = json_decode((string) $resposta, true);

        return is_array($lista) ? array_values(array_filter($lista, 'is_string')) : [];
    }
}

if (! function_exists('checklistFotosPorLocal')) {
    /**
     * Fotos agrupadas pelo lugar a que pertencem: o idItem da pergunta ou
     * 'geral' (foto do checklist, sem pergunta), na ordem de envio.
     *
     * @param  list<object>  $fotos  linhas de os_checklist_anexos (idAnexo, idItem)
     * @return array<int|string, list<object>>
     */
    function checklistFotosPorLocal(array $fotos): array
    {
        $grupos = [];
        foreach ($fotos as $foto) {
            $chave = $foto->idItem === null ? 'geral' : (int) $foto->idItem;
            $grupos[$chave][] = $foto;
        }

        return $grupos;
    }
}

if (! function_exists('checklistFotosDoCliente')) {
    /**
     * Fotos da via do cliente: só as das perguntas visíveis a ele. As fotos
     * gerais do checklist são internas e não saem nessa via.
     *
     * @param  list<object>                  $fotos
     * @param  list<array<string, mixed>>    $itensVisiveis  perguntas já filtradas (checklistItensDoCliente)
     * @return list<object>
     */
    function checklistFotosDoCliente(array $fotos, array $itensVisiveis): array
    {
        $ids = array_map('intval', array_column($itensVisiveis, 'id'));

        return array_values(array_filter($fotos, static fn (object $foto) => $foto->idItem !== null && in_array((int) $foto->idItem, $ids, true)));
    }
}

if (! function_exists('checklistFotoPodeReceber')) {
    /**
     * Diz se a pergunta (ou o checklist, com $idItem null) aceita mais fotos,
     * e devolve o motivo quando não aceita.
     *
     * @param  list<array<string, mixed>>  $itens       perguntas do snapshot
     * @param  int                         $noLocal     fotos já enviadas nesse lugar
     * @param  int                         $noChecklist fotos já enviadas no checklist inteiro
     * @param  int                         $novas       quantas estão chegando agora
     */
    function checklistFotoPodeReceber(array $itens, ?int $idItem, int $noLocal, int $noChecklist, int $novas): ?string
    {
        if ($idItem !== null) {
            $permite = false;
            foreach ($itens as $item) {
                if ((int) $item['id'] === $idItem) {
                    $permite = ! empty($item['permiteFoto']);
                    break;
                }
            }
            if (! $permite) {
                return 'Esta pergunta não aceita fotos.';
            }
        }

        if ($noLocal + $novas > CHECKLIST_LIMITES['fotosPorLocal']) {
            return 'Cada pergunta aceita até ' . CHECKLIST_LIMITES['fotosPorLocal'] . ' fotos.';
        }

        if ($noChecklist + $novas > CHECKLIST_LIMITES['fotosTotal']) {
            return 'Um checklist aceita até ' . CHECKLIST_LIMITES['fotosTotal'] . ' fotos.';
        }

        return null;
    }
}

if (! function_exists('checklistSnapshotReconstruido')) {
    /**
     * Snapshot de um checklist do sistema antigo, que não guardava o modelo da
     * época. NÃO é a cópia histórica: é uma reconstrução a partir do modelo
     * atual, marcada com 'reconstruido' para a tela avisar.
     *
     * O que se aproveita é só o que os dados provam:
     * - entram apenas as perguntas que têm resposta gravada (uma resposta
     *   aponta para a pergunta que existia quando foi dada); perguntas sem
     *   resposta não entram, porque não há como saber se existiam;
     * - resposta que aponta para uma pergunta que não existe mais no modelo
     *   ganha uma pergunta "não encontrada", para a resposta não sumir;
     * - nada é marcado como visível ao cliente nem como aceitando fotos, porque
     *   o sistema antigo não tinha essas escolhas;
     * - a versão do modelo é 0 (desconhecida) e a etapa fica 'qualquer'.
     *
     * @param  array<string, mixed>|null        $modelo           linha de checklist_models, se ainda existir
     * @param  list<array<string, mixed>>       $itensDoModelo    linhas de checklist_items do modelo
     * @param  list<int|string>                 $idsRespondidos   idItem de cada resposta do checklist
     * @return array{modelo: array<string, mixed>, itens: list<array<string, mixed>>, reconstruido: true}
     */
    function checklistSnapshotReconstruido(?array $modelo, array $itensDoModelo, array $idsRespondidos): array
    {
        $porId = [];
        foreach ($itensDoModelo as $item) {
            $porId[(int) $item['idItem']] = $item;
        }

        $itens = [];
        foreach (array_values(array_unique(array_map('intval', $idsRespondidos))) as $id) {
            $item = $porId[$id] ?? null;
            $itens[] = [
                'id' => $id,
                'nome' => $item !== null ? (string) $item['nomeItem'] : 'Pergunta não encontrada no modelo atual (ID ' . $id . ')',
                'tipo' => $item !== null ? (string) $item['tipoResposta'] : 'texto',
                'opcoes' => $item !== null ? checklistOpcoes($item['opcoesResposta'] ?? '') : [],
                'obrigatorio' => false,
                'ordem' => $item !== null ? (int) $item['ordem'] : 999999,
                'grupo' => null,
                'visivelCliente' => false,
                'permiteFoto' => false,
            ];
        }

        usort($itens, static fn (array $a, array $b) => [$a['ordem'], $a['id']] <=> [$b['ordem'], $b['id']]);

        return [
            'modelo' => [
                'id' => $modelo !== null ? (int) $modelo['idChecklist'] : 0,
                'nome' => $modelo !== null ? (string) $modelo['nomeModelo'] : 'Modelo não encontrado',
                'etapa' => 'qualquer',
                'categoria' => ($modelo['tipoEquipamento'] ?? '') !== '' ? (string) $modelo['tipoEquipamento'] : null,
                'versao' => 0,
                'descricao' => null,
            ],
            'itens' => $itens,
            'reconstruido' => true,
        ];
    }
}

if (! function_exists('checklistEhReconstruido')) {
    /** @param  array<string, mixed>  $snapshot */
    function checklistEhReconstruido(array $snapshot): bool
    {
        return ! empty($snapshot['reconstruido']);
    }
}

if (! function_exists('checklistRespostasDaVia')) {
    /**
     * Respostas que a via entrega. Na via interna, todas. Na via do cliente,
     * só as das perguntas visíveis a ele, e a observação só quando o técnico a
     * marcou como visível ao cliente; o resto não chega nem à view.
     *
     * @param  array<int, array<string, mixed>>  $respostas   por idItem
     * @param  list<array<string, mixed>>        $itensDaVia  perguntas que a via mostra
     * @return array<int, array<string, mixed>>
     */
    function checklistRespostasDaVia(array $respostas, array $itensDaVia, bool $viaCliente): array
    {
        if (! $viaCliente) {
            return $respostas;
        }

        $saida = [];
        foreach ($itensDaVia as $item) {
            $id = (int) $item['id'];
            if (! isset($respostas[$id])) {
                continue;
            }

            $linha = $respostas[$id];
            $mostra = ! empty($linha['observacaoCliente']) && (string) ($linha['observacao'] ?? '') !== '';
            $saida[$id] = [
                'resposta' => (string) ($linha['resposta'] ?? ''),
                'observacao' => $mostra ? (string) $linha['observacao'] : null,
                'observacaoCliente' => $mostra,
            ];
        }

        return $saida;
    }
}

if (! function_exists('checklistPreenchimentoDaVia')) {
    /**
     * O registro do checklist como a via o entrega: na via do cliente, sem as
     * observações gerais (internas).
     */
    function checklistPreenchimentoDaVia(object $preenchimento, bool $viaCliente): object
    {
        $copia = clone $preenchimento;
        if ($viaCliente) {
            $copia->observacoes = null;
        }

        return $copia;
    }
}

if (! function_exists('checklistApagarArquivosDasFotos')) {
    /**
     * Apaga do disco a foto e a miniatura de cada linha de os_checklist_anexos.
     * Chamar só depois de as linhas terem sido removidas com sucesso.
     *
     * @param  list<object>  $fotos
     */
    function checklistApagarArquivosDasFotos(array $fotos): void
    {
        foreach ($fotos as $foto) {
            foreach ([false, true] as $miniatura) {
                $arquivo = armazenamentoArquivoDoAnexo($foto, $miniatura);
                if ($arquivo !== null) {
                    @unlink($arquivo);
                }
            }
        }
    }
}

if (! function_exists('checklistMontarVia')) {
    /**
     * Tudo o que uma via (interna ou do cliente) entrega à impressão e ao PDF,
     * já filtrado. É a única porta: as views não recebem nada além disto, então
     * o que é interno não chega a elas na via do cliente.
     *
     * Via do cliente: só as perguntas visíveis a ele; as respostas delas, com a
     * observação apenas se marcada como visível; as fotos dessas perguntas
     * (nenhuma foto geral); sem as observações gerais do checklist.
     *
     * @param  array{modelo: array<string, mixed>, itens: list<array<string, mixed>>}  $snapshot
     * @param  array<int, array<string, mixed>>                                         $respostas  por idItem
     * @param  list<object>                                                             $fotos      linhas de os_checklist_anexos
     * @return array{preenchimento: object, itens: list<array<string, mixed>>, respostas: array<int, array<string, mixed>>, fotos: list<object>}
     */
    function checklistMontarVia(object $preenchimento, array $snapshot, array $respostas, array $fotos, bool $viaCliente): array
    {
        $itens = $viaCliente ? checklistItensDoCliente($snapshot['itens']) : $snapshot['itens'];

        return [
            'preenchimento' => checklistPreenchimentoDaVia($preenchimento, $viaCliente),
            'itens' => $itens,
            'respostas' => checklistRespostasDaVia($respostas, $itens, $viaCliente),
            'fotos' => $viaCliente ? checklistFotosDoCliente($fotos, $itens) : $fotos,
        ];
    }
}
