<?php

use PHPUnit\Framework\Attributes\DataProvider;

require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'checklist_helper.php';

/**
 * Regras puras dos checklists técnicos (Ytech-OS): validação dos itens do
 * modelo, snapshot, validação das respostas, rótulos, resumo e via do cliente.
 */
final class ChecklistHelperTest extends MaposTestCase
{
    // --- Itens do modelo ----------------------------------------------------

    public function testItensValidosSaemOrdenadosEPelaOrdemInformada(): void
    {
        $r = checklistItensDoPost([
            ['nome' => 'Tela', 'tipo' => 'conformidade', 'ordem' => '2'],
            ['nome' => 'Bateria', 'tipo' => 'numero', 'ordem' => '1', 'obrigatorio' => '1'],
        ]);

        $this->assertSame([], $r['erros']);
        $this->assertSame(['Bateria', 'Tela'], array_column($r['itens'], 'nome'));
        $this->assertSame([1, 2], array_column($r['itens'], 'ordem'));
        $this->assertTrue($r['itens'][0]['obrigatorio']);
        $this->assertFalse($r['itens'][1]['obrigatorio']);
    }

    public function testLinhaTotalmenteVaziaEhIgnorada(): void
    {
        $r = checklistItensDoPost([
            ['nome' => 'Tela', 'tipo' => 'conformidade'],
            ['nome' => '', 'tipo' => 'conformidade', 'opcoes' => '', 'grupo' => ''],
        ]);

        $this->assertSame([], $r['erros']);
        $this->assertCount(1, $r['itens']);
    }

    public function testSemNenhumaPerguntaHaErroGeral(): void
    {
        $this->assertArrayHasKey('_geral', checklistItensDoPost([])['erros']);
        $this->assertArrayHasKey('_geral', checklistItensDoPost(null)['erros']);
        $this->assertArrayHasKey('_geral', checklistItensDoPost([['nome' => '']])['erros']);
    }

    public function testNomeETipoSaoObrigatorios(): void
    {
        $r = checklistItensDoPost([['nome' => '', 'tipo' => 'conformidade', 'grupo' => 'Tela'], ['nome' => 'X', 'tipo' => 'inventado']]);

        $this->assertArrayHasKey('nome', $r['erros'][0]);
        $this->assertArrayHasKey('tipo', $r['erros'][1]);
    }

    public function testSelecaoExigeDuasOpcoes(): void
    {
        $uma = checklistItensDoPost([['nome' => 'Cor', 'tipo' => 'selecao_unica', 'opcoes' => "Preto\n\nPreto"]]);
        $duas = checklistItensDoPost([['nome' => 'Cor', 'tipo' => 'selecao_multipla', 'opcoes' => "Preto\nBranco"]]);

        $this->assertArrayHasKey('opcoes', $uma['erros'][0]);
        $this->assertSame([], $duas['erros']);
        $this->assertSame(['Preto', 'Branco'], $duas['itens'][0]['opcoes']);
    }

    public function testTiposSemOpcoesIgnoramOTextoDeOpcoes(): void
    {
        $r = checklistItensDoPost([['nome' => 'Tela', 'tipo' => 'conformidade', 'opcoes' => "A\nB"]]);

        $this->assertSame([], $r['itens'][0]['opcoes']);
    }

    public function testVisivelAoClienteVemDoCheckboxComCampoOculto(): void
    {
        // A view manda 0 antes do checkbox; marcado, o 1 vence. Ausente, vale o padrão (visível).
        $r = checklistItensDoPost([
            ['nome' => 'A', 'tipo' => 'texto', 'visivelCliente' => '0'],
            ['nome' => 'B', 'tipo' => 'texto', 'visivelCliente' => '1'],
            ['nome' => 'C', 'tipo' => 'texto'],
        ]);

        $this->assertSame([false, true, true], array_column($r['itens'], 'visivelCliente'));
    }

    public function testIdDeItemSoAceitaInteiroPositivo(): void
    {
        $r = checklistItensDoPost([
            ['id' => '7', 'nome' => 'A', 'tipo' => 'texto'],
            ['id' => '-1', 'nome' => 'B', 'tipo' => 'texto'],
            ['id' => 'x', 'nome' => 'C', 'tipo' => 'texto'],
        ]);

        $this->assertSame([7, null, null], array_column($r['itens'], 'id'));
    }

    // --- Snapshot -----------------------------------------------------------

    public function testSnapshotCopiaOModeloEAsPerguntasDaEpoca(): void
    {
        $modelo = ['idChecklist' => 3, 'nomeModelo' => 'Notebook entrada', 'etapa' => 'entrada', 'tipoEquipamento' => 'Notebook', 'versao' => 4, 'descricao' => ''];
        $itens = [
            ['idItem' => 11, 'nomeItem' => 'Tela', 'tipoResposta' => 'conformidade', 'opcoesResposta' => null, 'obrigatorio' => 1, 'ordem' => 2, 'grupo' => 'Visual', 'visivelCliente' => 1],
            ['idItem' => 10, 'nomeItem' => 'Cor', 'tipoResposta' => 'selecao_unica', 'opcoesResposta' => "Preto\nBranco", 'obrigatorio' => 0, 'ordem' => 1, 'grupo' => null, 'visivelCliente' => 0],
        ];

        $snapshot = checklistSnapshot($modelo, $itens);

        // O administrador altera o modelo e as perguntas depois.
        $modelo['nomeModelo'] = 'Outro nome';
        $itens[0]['nomeItem'] = 'Tela trocada';
        $itens[1]['opcoesResposta'] = "Azul\nVerde";

        $this->assertSame('Notebook entrada', $snapshot['modelo']['nome']);
        $this->assertSame(4, $snapshot['modelo']['versao']);
        $this->assertSame(['Cor', 'Tela'], array_column($snapshot['itens'], 'nome'));
        $this->assertSame(['Preto', 'Branco'], $snapshot['itens'][0]['opcoes']);
        $this->assertFalse($snapshot['itens'][0]['visivelCliente']);
        $this->assertNull($snapshot['itens'][0]['grupo']);
    }

    public function testSnapshotVoltaDoJsonIgual(): void
    {
        $snapshot = checklistSnapshot(
            ['idChecklist' => 1, 'nomeModelo' => 'Ação', 'etapa' => 'saida'],
            [['idItem' => 1, 'nomeItem' => 'Teste ção', 'tipoResposta' => 'texto', 'obrigatorio' => 0, 'ordem' => 1]]
        );

        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $this->assertSame($snapshot, checklistSnapshotDecodificar($json));
    }

    #[DataProvider('snapshotsInvalidos')]
    public function testSnapshotInvalidoEhRejeitado(?string $json): void
    {
        $this->assertNull(checklistSnapshotDecodificar($json));
    }

    public static function snapshotsInvalidos(): array
    {
        return [
            'nulo' => [null],
            'vazio' => [''],
            'não é json' => ['{quebrado'],
            'sem itens' => ['{"modelo":{}}'],
            'itens não é lista' => ['{"modelo":{},"itens":"x"}'],
        ];
    }

    // --- Respostas ----------------------------------------------------------

    private static function itens(): array
    {
        return [
            ['id' => 1, 'nome' => 'Tela', 'tipo' => 'conformidade', 'opcoes' => [], 'obrigatorio' => true],
            ['id' => 2, 'nome' => 'Liga', 'tipo' => 'boolean', 'opcoes' => [], 'obrigatorio' => false],
            ['id' => 3, 'nome' => 'Nº de série', 'tipo' => 'texto', 'opcoes' => [], 'obrigatorio' => false],
            ['id' => 4, 'nome' => 'Tensão', 'tipo' => 'numero', 'opcoes' => [], 'obrigatorio' => false],
            ['id' => 5, 'nome' => 'Cor', 'tipo' => 'selecao_unica', 'opcoes' => ['Preto', 'Branco'], 'obrigatorio' => false],
            ['id' => 6, 'nome' => 'Acessórios', 'tipo' => 'selecao_multipla', 'opcoes' => ['Carregador', 'Mouse', 'Bolsa'], 'obrigatorio' => false],
        ];
    }

    public function testRespostasValidasSaoNormalizadas(): void
    {
        $r = checklistRespostasDoPost(self::itens(), [
            1 => 'nao_conforme',
            2 => 'sim',
            3 => '  ABC123  ',
            4 => '12,5',
            5 => 'Preto',
            6 => ['Bolsa', 'Carregador'],
        ], [1 => '  trinca no canto '], true);

        $this->assertSame([], $r['erros']);
        $this->assertSame('nao_conforme', $r['respostas'][1]['resposta']);
        $this->assertSame('trinca no canto', $r['respostas'][1]['observacao']);
        $this->assertSame('ABC123', $r['respostas'][3]['resposta']);
        $this->assertSame('12.5', $r['respostas'][4]['resposta']);
        // Na ordem das opções do modelo, não na do POST.
        $this->assertSame('["Carregador","Bolsa"]', $r['respostas'][6]['resposta']);
    }

    public function testObrigatoriaSoBarraAoConcluir(): void
    {
        $rascunho = checklistRespostasDoPost(self::itens(), [], [], false);
        $conclusao = checklistRespostasDoPost(self::itens(), [], [], true);

        $this->assertSame([], $rascunho['erros']);
        $this->assertSame([], $rascunho['respostas']);
        $this->assertSame([1], array_keys($conclusao['erros']));
    }

    #[DataProvider('respostasInvalidas')]
    public function testValorInvalidoEhErroAteNoRascunho(int $idItem, $valor): void
    {
        $r = checklistRespostasDoPost(self::itens(), [$idItem => $valor], [], false);

        $this->assertArrayHasKey($idItem, $r['erros']);
        $this->assertArrayNotHasKey($idItem, $r['respostas']);
    }

    public static function respostasInvalidas(): array
    {
        return [
            'conformidade inexistente' => [1, 'talvez'],
            'boolean fora de sim/nao' => [2, 'quem sabe'],
            'numero com letras' => [4, '12abc'],
            'numero grande demais' => [4, str_repeat('9', 25)],
            'selecao unica fora das opções' => [5, 'Azul'],
            'selecao multipla com opção fora' => [6, ['Mouse', 'Fone']],
            'texto grande demais' => [3, str_repeat('a', CHECKLIST_LIMITES['texto'] + 1)],
            'lista onde se espera texto' => [3, ['a']],
        ];
    }

    public function testObservacaoGrandeDemaisEhErro(): void
    {
        $r = checklistRespostasDoPost(self::itens(), [1 => 'conforme'], [1 => str_repeat('x', CHECKLIST_LIMITES['observacao'] + 1)], true);

        $this->assertArrayHasKey(1, $r['erros']);
    }

    public function testIdDeItemForaDoSnapshotEhIgnorado(): void
    {
        $r = checklistRespostasDoPost(self::itens(), [1 => 'conforme', 999 => 'sim'], [999 => 'obs'], true);

        $this->assertSame([], $r['erros']);
        $this->assertSame([1], array_keys($r['respostas']));
    }

    public function testObservacaoSemRespostaFicaGravada(): void
    {
        $r = checklistRespostasDoPost(self::itens(), [], [3 => 'cliente não soube informar'], false);

        $this->assertSame(['resposta' => '', 'observacao' => 'cliente não soube informar', 'observacaoCliente' => false], $r['respostas'][3]);
    }

    #[DataProvider('numeros')]
    public function testNumeroNormalizado(string $entrada, ?string $esperado): void
    {
        $this->assertSame($esperado, checklistNumeroNormalizado($entrada));
    }

    public static function numeros(): array
    {
        return [
            'inteiro' => ['12', '12'],
            'decimal com ponto' => ['12.5', '12.5'],
            'decimal com vírgula' => ['12,5', '12.5'],
            'milhar brasileiro' => ['1.234,56', '1234.56'],
            'negativo' => ['-3', '-3'],
            'com espaços' => [' 7 ', '7'],
            'letras' => ['abc', null],
            'vazio' => ['', null],
            'dois pontos' => ['1.2.3', null],
            'só vírgula' => [',', null],
        ];
    }

    // --- Apresentação -------------------------------------------------------

    public function testRotulosDasRespostas(): void
    {
        $itens = self::itens();

        $this->assertSame('Não conforme', checklistRotuloDaResposta($itens[0], 'nao_conforme'));
        $this->assertSame('Sim', checklistRotuloDaResposta($itens[1], 'sim'));
        $this->assertSame('Não', checklistRotuloDaResposta($itens[1], 'nao'));
        $this->assertSame('Carregador, Bolsa', checklistRotuloDaResposta($itens[5], '["Carregador","Bolsa"]'));
        $this->assertSame('', checklistRotuloDaResposta($itens[0], null));
        $this->assertSame('12.5', checklistRotuloDaResposta($itens[3], '12.5'));
    }

    public function testResumoContaRespondidasPendenciasEConformidade(): void
    {
        $resumo = checklistResumo(self::itens(), [
            1 => ['resposta' => 'nao_conforme'],
            2 => ['resposta' => 'sim'],
            3 => ['resposta' => ''],
        ]);

        $this->assertSame(6, $resumo['total']);
        $this->assertSame(2, $resumo['respondidas']);
        $this->assertSame(0, $resumo['obrigatoriasPendentes']);
        $this->assertSame(1, $resumo['conformidade']['nao_conforme']);
        $this->assertSame(0, $resumo['conformidade']['conforme']);

        $this->assertSame(1, checklistResumo(self::itens(), [])['obrigatoriasPendentes']);
    }

    public function testViaDoClienteSoTemAsPerguntasVisiveis(): void
    {
        $itens = [
            ['id' => 1, 'nome' => 'Tela', 'visivelCliente' => true],
            ['id' => 2, 'nome' => 'Margem interna do reparo', 'visivelCliente' => false],
            ['id' => 3, 'nome' => 'Bateria'],
        ];

        $this->assertSame([1], array_column(checklistItensDoCliente($itens), 'id'));
    }

    public function testAgrupaPorSecaoMantendoAOrdem(): void
    {
        $grupos = checklistAgruparPorGrupo([
            ['id' => 1, 'grupo' => 'Tela'],
            ['id' => 2, 'grupo' => null],
            ['id' => 3, 'grupo' => 'Tela'],
        ]);

        $this->assertSame(['Tela', ''], array_keys($grupos));
        $this->assertSame([1, 3], array_column($grupos['Tela'], 'id'));
    }

    public function testMarcadasAceitaJsonDoBancoEListaDoPost(): void
    {
        $this->assertSame(['A', 'B'], checklistMarcadas('["A","B"]'));
        $this->assertSame(['A'], checklistMarcadas(['A', 5]));
        $this->assertSame([], checklistMarcadas('não é json'));
        $this->assertSame([], checklistMarcadas(null));
    }

    public function testOpcoesSemRepeticaoNemLinhasVazias(): void
    {
        $this->assertSame(['A', 'B'], checklistOpcoes("A\r\n\r\n B \nA"));
        $this->assertSame([], checklistOpcoes(null));
    }

    // --- Fotografias --------------------------------------------------------

    private static function foto(int $id, ?int $idItem): object
    {
        return (object) ['idAnexo' => $id, 'idItem' => $idItem];
    }

    public function testPermiteFotoVemDoCheckboxENoSnapshot(): void
    {
        $r = checklistItensDoPost([
            ['nome' => 'A', 'tipo' => 'texto', 'permiteFoto' => '1'],
            ['nome' => 'B', 'tipo' => 'texto'],
        ]);
        $this->assertSame([true, false], array_column($r['itens'], 'permiteFoto'));

        $snapshot = checklistSnapshot(
            ['idChecklist' => 1, 'nomeModelo' => 'M'],
            [
                ['idItem' => 1, 'nomeItem' => 'A', 'tipoResposta' => 'texto', 'obrigatorio' => 0, 'ordem' => 1, 'permiteFoto' => 1],
                ['idItem' => 2, 'nomeItem' => 'B', 'tipoResposta' => 'texto', 'obrigatorio' => 0, 'ordem' => 2],
            ]
        );
        $this->assertSame([true, false], array_column($snapshot['itens'], 'permiteFoto'));
    }

    public function testFotosAgrupadasPorPerguntaEGeral(): void
    {
        $grupos = checklistFotosPorLocal([self::foto(1, 10), self::foto(2, null), self::foto(3, 10), self::foto(4, 11)]);

        $this->assertSame([10, 'geral', 11], array_keys($grupos));
        $this->assertSame([1, 3], array_map(static fn ($f) => $f->idAnexo, $grupos[10]));
        $this->assertSame([2], array_map(static fn ($f) => $f->idAnexo, $grupos['geral']));
    }

    public function testViaDoClienteSoTemFotosDePerguntasVisiveis(): void
    {
        $visiveis = [['id' => 10, 'nome' => 'Tela', 'visivelCliente' => true]];
        $fotos = [self::foto(1, 10), self::foto(2, 11), self::foto(3, null)];

        $this->assertSame([1], array_map(static fn ($f) => $f->idAnexo, checklistFotosDoCliente($fotos, $visiveis)));
        $this->assertSame([], checklistFotosDoCliente($fotos, []));
    }

    public function testLimitesEPermissaoDeFotos(): void
    {
        $itens = [
            ['id' => 10, 'permiteFoto' => true],
            ['id' => 11, 'permiteFoto' => false],
        ];
        $porLocal = CHECKLIST_LIMITES['fotosPorLocal'];
        $total = CHECKLIST_LIMITES['fotosTotal'];

        $this->assertNull(checklistFotoPodeReceber($itens, 10, 0, 0, 3));
        $this->assertNull(checklistFotoPodeReceber($itens, null, 0, 0, 1), 'foto geral não depende de pergunta');
        $this->assertNotNull(checklistFotoPodeReceber($itens, 11, 0, 0, 1), 'pergunta sem permiteFoto');
        $this->assertNotNull(checklistFotoPodeReceber($itens, 99, 0, 0, 1), 'pergunta que não existe no snapshot');
        $this->assertNull(checklistFotoPodeReceber($itens, 10, $porLocal - 1, 0, 1));
        $this->assertNotNull(checklistFotoPodeReceber($itens, 10, $porLocal - 1, 0, 2), 'passa do limite da pergunta');
        $this->assertNotNull(checklistFotoPodeReceber($itens, 10, 0, $total, 1), 'passa do limite do checklist');
        $this->assertNotNull(checklistFotoPodeReceber($itens, null, $porLocal, 0, 1), 'passa do limite das fotos gerais');
    }

    // --- Via do cliente -----------------------------------------------------

    private static function snapshotDeVia(): array
    {
        return [
            'modelo' => ['id' => 1, 'nome' => 'Notebook', 'etapa' => 'entrada'],
            'itens' => [
                ['id' => 1, 'nome' => 'Tela', 'tipo' => 'conformidade', 'opcoes' => [], 'obrigatorio' => false, 'ordem' => 1, 'grupo' => null, 'visivelCliente' => true, 'permiteFoto' => true],
                ['id' => 2, 'nome' => 'Margem do reparo', 'tipo' => 'texto', 'opcoes' => [], 'obrigatorio' => false, 'ordem' => 2, 'grupo' => null, 'visivelCliente' => false, 'permiteFoto' => true],
                ['id' => 3, 'nome' => 'Bateria', 'tipo' => 'conformidade', 'opcoes' => [], 'obrigatorio' => false, 'ordem' => 3, 'grupo' => null, 'visivelCliente' => true, 'permiteFoto' => false],
            ],
        ];
    }

    private static function respostasDeVia(): array
    {
        return [
            1 => ['resposta' => 'nao_conforme', 'observacao' => 'trinca no canto', 'observacaoCliente' => true],
            2 => ['resposta' => 'custo alto', 'observacao' => 'cliente enrolado, cobrar mais', 'observacaoCliente' => false],
            3 => ['resposta' => 'conforme', 'observacao' => 'nota interna do técnico', 'observacaoCliente' => false],
        ];
    }

    public function testObservacaoDaPerguntaSoViraDoClienteQuandoMarcada(): void
    {
        $itens = [['id' => 1, 'tipo' => 'texto', 'obrigatorio' => false], ['id' => 2, 'tipo' => 'texto', 'obrigatorio' => false]];

        $r = checklistRespostasDoPost($itens, [1 => 'a', 2 => 'b'], [1 => 'x', 2 => 'y'], false, [1 => '1']);

        $this->assertTrue($r['respostas'][1]['observacaoCliente']);
        $this->assertFalse($r['respostas'][2]['observacaoCliente'], 'sem a marca, a observação é interna');
    }

    public function testMarcaDeObservacaoSemTextoNaoCria(): void
    {
        $itens = [['id' => 1, 'tipo' => 'texto', 'obrigatorio' => false]];

        $r = checklistRespostasDoPost($itens, [1 => 'a'], [1 => '   '], false, [1 => '1']);

        $this->assertFalse($r['respostas'][1]['observacaoCliente']);
        $this->assertNull($r['respostas'][1]['observacao']);
    }

    public function testViaInternaEntregaTudo(): void
    {
        $preenchimento = (object) ['observacoes' => 'interna geral', 'status' => 'concluido'];
        $fotos = [self::foto(1, 1), self::foto(2, 2), self::foto(3, null)];

        $via = checklistMontarVia($preenchimento, self::snapshotDeVia(), self::respostasDeVia(), $fotos, false);

        $this->assertSame([1, 2, 3], array_column($via['itens'], 'id'));
        $this->assertSame([1, 2, 3], array_keys($via['respostas']));
        $this->assertSame('cliente enrolado, cobrar mais', $via['respostas'][2]['observacao']);
        $this->assertSame('interna geral', $via['preenchimento']->observacoes);
        $this->assertCount(3, $via['fotos']);
    }

    public function testViaDoClienteNaoVazaNadaInterno(): void
    {
        $preenchimento = (object) ['observacoes' => 'interna geral', 'status' => 'concluido'];
        $fotos = [self::foto(1, 1), self::foto(2, 2), self::foto(3, null)];

        $via = checklistMontarVia($preenchimento, self::snapshotDeVia(), self::respostasDeVia(), $fotos, true);

        // Só as perguntas visíveis.
        $this->assertSame([1, 3], array_column($via['itens'], 'id'));
        $this->assertSame([1, 3], array_keys($via['respostas']));
        // Observação só quando marcada para o cliente.
        $this->assertSame('trinca no canto', $via['respostas'][1]['observacao']);
        $this->assertNull($via['respostas'][3]['observacao'], 'observação não marcada é interna');
        // Nada da pergunta interna, nem a resposta, nem a observação.
        $this->assertStringNotContainsString('cobrar mais', json_encode($via, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('nota interna', json_encode($via, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('custo alto', json_encode($via, JSON_UNESCAPED_UNICODE));
        // Observações gerais e fotos gerais/da pergunta interna ficam de fora.
        $this->assertNull($via['preenchimento']->observacoes);
        $this->assertSame([1], array_map(static fn ($f) => $f->idAnexo, $via['fotos']));
    }

    public function testViaDoClienteNaoAlteraORegistroOriginal(): void
    {
        $preenchimento = (object) ['observacoes' => 'interna geral'];

        checklistMontarVia($preenchimento, self::snapshotDeVia(), self::respostasDeVia(), [], true);

        $this->assertSame('interna geral', $preenchimento->observacoes);
    }

    public function testViaDoClienteComTodasAsPerguntasInternasFicaVazia(): void
    {
        $snapshot = self::snapshotDeVia();
        foreach ($snapshot['itens'] as &$item) {
            $item['visivelCliente'] = false;
        }
        unset($item);

        $via = checklistMontarVia((object) ['observacoes' => 'x'], $snapshot, self::respostasDeVia(), [self::foto(1, 1)], true);

        $this->assertSame([], $via['itens']);
        $this->assertSame([], $via['respostas']);
        $this->assertSame([], $via['fotos']);
    }

    // --- Registros do sistema antigo ---------------------------------------

    public function testSnapshotReconstruidoSoTemPerguntasComRespostaENadaDeVisivelAoCliente(): void
    {
        $modelo = ['idChecklist' => 7, 'nomeModelo' => 'Notebook antigo', 'tipoEquipamento' => 'Notebook'];
        $itens = [
            ['idItem' => 1, 'nomeItem' => 'Tela', 'tipoResposta' => 'boolean', 'opcoesResposta' => null, 'ordem' => 2, 'obrigatorio' => 1],
            ['idItem' => 2, 'nomeItem' => 'Cor', 'tipoResposta' => 'selecao_unica', 'opcoesResposta' => "Preto\nBranco", 'ordem' => 1, 'obrigatorio' => 0],
            ['idItem' => 3, 'nomeItem' => 'Sem resposta', 'tipoResposta' => 'texto', 'opcoesResposta' => null, 'ordem' => 3, 'obrigatorio' => 0],
        ];

        $s = checklistSnapshotReconstruido($modelo, $itens, [1, '2', 1]);

        $this->assertTrue($s['reconstruido']);
        $this->assertTrue(checklistEhReconstruido($s));
        $this->assertSame(['Cor', 'Tela'], array_column($s['itens'], 'nome'), 'só as respondidas, na ordem do modelo');
        $this->assertSame([false, false], array_column($s['itens'], 'visivelCliente'));
        $this->assertSame([false, false], array_column($s['itens'], 'permiteFoto'));
        $this->assertSame(['Preto', 'Branco'], $s['itens'][0]['opcoes']);
        $this->assertSame(0, $s['modelo']['versao'], 'a versão da época é desconhecida');
        $this->assertSame('qualquer', $s['modelo']['etapa']);
        $this->assertSame('Notebook antigo', $s['modelo']['nome']);
    }

    public function testRespostaDePerguntaQueNaoExisteMaisNaoSome(): void
    {
        $s = checklistSnapshotReconstruido(null, [], [42]);

        $this->assertCount(1, $s['itens']);
        $this->assertSame(42, $s['itens'][0]['id']);
        $this->assertStringContainsString('não encontrada', $s['itens'][0]['nome']);
        $this->assertSame('Modelo não encontrado', $s['modelo']['nome']);
    }

    public function testSnapshotReconstruidoSobreviveAoJson(): void
    {
        $s = checklistSnapshotReconstruido(['idChecklist' => 1, 'nomeModelo' => 'M'], [], []);

        $volta = checklistSnapshotDecodificar(json_encode($s, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $this->assertSame($s, $volta);
        $this->assertTrue(checklistEhReconstruido($volta));
        $this->assertFalse(checklistEhReconstruido(self::snapshotDeVia()));
    }

    public function testEtapaDosRegistrosAntigosNaoViraEntrada(): void
    {
        $this->assertSame('Entrada', checklistEtapaRotulo('entrada'));
        $this->assertStringContainsString('não informada', checklistEtapaRotulo('nao_informada'));
    }
}
