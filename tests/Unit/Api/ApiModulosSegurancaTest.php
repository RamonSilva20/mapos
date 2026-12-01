<?php

require_once dirname(__DIR__, 2) . '/Support/ApiCenario.php';

/**
 * Casos negados dos módulos da API v2, executados pela API inteira (rotas,
 * token, permissão, módulo e models reais sobre o SQLite): registro de outro
 * cliente, item de outra OS, OS fechada, grupo maior, captcha reutilizado,
 * campos internos fora da área do cliente, PATCH com valor inválido e as
 * regras de estoque.
 */
final class ApiModulosSegurancaTest extends MaposTestCase
{
    private ApiCenario $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new ApiCenario($this->db);
    }

    protected function tearDown(): void
    {
        $this->api->encerrar();
        parent::tearDown();
    }

    // --- Área do cliente -------------------------------------------------

    public function testClienteNaoVeOsCompraNemCobrancaDeOutro(): void
    {
        $ana = $this->api->cliente('Ana', 'ana@x.com');
        $bruno = $this->api->cliente('Bruno', 'bruno@x.com');
        $this->db->insert('os', ['clientes_id' => $bruno, 'usuarios_id' => 1, 'status_id' => OsStatusTabela::id('Aberto'), 'dataInicial' => '2026-11-01']);
        $osDoBruno = (int) $this->db->insert_id();
        $this->db->insert('vendas', ['clientes_id' => $bruno, 'usuarios_id' => 1, 'status' => 'Aberto', 'dataVenda' => '2026-11-01']);
        $vendaDoBruno = (int) $this->db->insert_id();
        $this->db->insert('cobrancas', ['clientes_id' => $bruno, 'os_id' => $osDoBruno, 'status' => 'waiting', 'total' => 1000, 'charge_id' => 'ch_1']);

        $token = $this->api->token('cliente', $ana);

        $this->assertSame(404, $this->api->chamar('GET', "/cliente/os/{$osDoBruno}", $token)->status);
        $this->assertSame(404, $this->api->chamar('GET', "/cliente/compras/{$vendaDoBruno}", $token)->status);
        $this->assertSame(404, $this->api->chamar('GET', "/cliente/os/{$osDoBruno}/pix", $token)->status);
        $this->assertSame([], $this->api->chamar('GET', '/cliente/cobrancas', $token)->corpo['data']);
    }

    public function testTokenDeClienteNaoAbreRotaDoPainel(): void
    {
        $token = $this->api->token('cliente', $this->api->cliente('Ana', 'ana@x.com'));

        $this->assertSame(401, $this->api->chamar('GET', '/os', $token)->status);
    }

    public function testClienteNaoRecebeObservacoesInternasHistoricoNemDadosDoGateway(): void
    {
        $ana = $this->api->cliente('Ana', 'ana@x.com');
        $this->db->insert('usuarios', ['nome' => 'Técnico', 'situacao' => 1, 'email' => 't@x.com']);
        $tecnico = (int) $this->db->insert_id();
        $this->db->insert('os', ['clientes_id' => $ana, 'usuarios_id' => $tecnico, 'status_id' => OsStatusTabela::id('Aberto'), 'dataInicial' => '2026-11-01', 'observacoes' => 'Visível ao cliente', 'laudoTecnico' => 'Tela trocada']);
        $os = (int) $this->db->insert_id();
        $this->db->insert('os_historico', ['os_id' => $os, 'status_anterior_id' => OsStatusTabela::id('Orçamento'), 'status_novo_id' => OsStatusTabela::id('Aberto'), 'usuarios_id' => $tecnico, 'data_hora' => '2026-11-01 10:00:00']);
        $this->db->insert('anotacoes_os', ['os_id' => $os, 'anotacao' => 'Cliente difícil', 'data_hora' => '2026-11-01 10:00:00']);
        $this->db->insert('vendas', ['clientes_id' => $ana, 'usuarios_id' => $tecnico, 'status' => 'Aberto', 'dataVenda' => '2026-11-01', 'observacoes' => 'Margem baixa', 'observacoes_cliente' => 'Obrigado!']);
        $venda = (int) $this->db->insert_id();
        $this->db->insert('cobrancas', ['clientes_id' => $ana, 'os_id' => $os, 'status' => 'waiting', 'total' => 1000, 'charge_id' => 'ch_interno', 'message' => 'erro do gateway']);

        $token = $this->api->token('cliente', $ana);

        $detalheOs = $this->api->chamar('GET', "/cliente/os/{$os}", $token);
        $this->assertSame(200, $detalheOs->status, json_encode($detalheOs->corpo));
        $this->assertArrayNotHasKey('historico', $detalheOs->corpo['data']);
        $this->assertArrayNotHasKey('anotacoes', $detalheOs->corpo['data']);
        $this->assertSame('Tela trocada', $detalheOs->corpo['data']['laudo_tecnico'], 'O laudo aparece na área do cliente do painel.');

        $compra = $this->api->chamar('GET', "/cliente/compras/{$venda}", $token);
        $this->assertSame(200, $compra->status, json_encode($compra->corpo));
        $this->assertArrayNotHasKey('observacoes', $compra->corpo['data']);
        $this->assertSame('Obrigado!', $compra->corpo['data']['observacoes_cliente']);

        $cobrancas = $this->api->chamar('GET', '/cliente/cobrancas', $token);
        $this->assertCount(1, $cobrancas->corpo['data']);
        $this->assertArrayNotHasKey('id_no_gateway', $cobrancas->corpo['data'][0]);
        $this->assertArrayNotHasKey('mensagem', $cobrancas->corpo['data'][0]);
    }

    public function testCaptchaValeUmaTentativa(): void
    {
        $captcha = $this->api->chamar('GET', '/cliente/auth/captcha');
        $this->assertSame(200, $captcha->status, json_encode($captcha->corpo));
        $desafio = $captcha->corpo['data']['desafio'];
        $cadastro = ['nome' => 'Carla', 'email' => 'carla@x.com', 'senha' => 'senha-forte-123', 'captcha_desafio' => $desafio, 'captcha_resposta' => 'errada'];

        $primeira = $this->api->chamar('POST', '/cliente/auth/cadastro', null, $cadastro);
        $this->assertSame(422, $primeira->status);
        $this->assertArrayHasKey('captcha_resposta', $primeira->corpo['erros'] ?? [], json_encode($primeira->corpo));

        $segunda = $this->api->chamar('POST', '/cliente/auth/cadastro', null, $cadastro);
        $this->assertSame(422, $segunda->status);
        $this->assertSame('captcha_usado', $segunda->corpo['codigo'], 'Errou: o mesmo desafio não vale de novo.');
        $this->assertSame(0, $this->db->count_all('clientes'));
    }

    public function testCaptchaCertoTambemNaoServeParaOutroCadastro(): void
    {
        $desafio = $this->api->chamar('GET', '/cliente/auth/captcha')->corpo['data']['desafio'];
        $jti = $this->db->get('api_captchas')->row()->jti;
        // Simula a primeira conta criada com este desafio.
        $this->db->where('jti', $jti)->update('api_captchas', ['usado_em' => date('Y-m-d H:i:s')]);

        $resposta = $this->api->chamar('POST', '/cliente/auth/cadastro', null, ['nome' => 'Dani', 'email' => 'dani@x.com', 'senha' => 'senha-forte-123', 'captcha_desafio' => $desafio, 'captcha_resposta' => 'qualquer']);

        $this->assertSame('captcha_usado', $resposta->corpo['codigo']);
    }

    // --- OS e vendas -----------------------------------------------------

    private function os(string $status = 'Aberto', int $faturado = 0): int
    {
        $this->db->insert('os', ['clientes_id' => 1, 'usuarios_id' => 1, 'status_id' => OsStatusTabela::id($status), 'faturado' => $faturado, 'dataInicial' => '2026-11-01', 'dataFinal' => '2026-11-10', 'descricaoProduto' => 'Celular']);

        return (int) $this->db->insert_id();
    }

    private function produto(int $estoque): int
    {
        $this->db->insert('produtos', ['descricao' => 'Tela', 'precoVenda' => 100, 'precoCompra' => 50, 'estoque' => $estoque, 'unidade' => 'UN']);

        return (int) $this->db->insert_id();
    }

    private function estoque(int $produto): int
    {
        return (int) $this->db->where('idProdutos', $produto)->get('produtos')->row()->estoque;
    }

    public function testItemDeOutraOsResponde404ENaoSome(): void
    {
        $this->api->cliente('Ana', 'ana@x.com');
        $token = $this->api->tokenDeUsuario(['vOs', 'eOs']);
        $produto = $this->produto(10);
        [$osA, $osB] = [$this->os(), $this->os()];
        $this->db->insert('produtos_os', ['os_id' => $osB, 'produtos_id' => $produto, 'quantidade' => 1, 'preco' => 100, 'subTotal' => 100]);
        $itemDaB = (int) $this->db->insert_id();

        $resposta = $this->api->chamar('DELETE', "/os/{$osA}/produtos/{$itemDaB}", $token);

        $this->assertSame(404, $resposta->status, json_encode($resposta->corpo));
        $this->assertSame(1, $this->db->where('idProdutos_os', $itemDaB)->count_all_results('produtos_os'));
    }

    public function testOsFaturadaNaoMuda(): void
    {
        $this->api->cliente('Ana', 'ana@x.com');
        $token = $this->api->tokenDeUsuario(['vOs', 'eOs']);
        $os = $this->os('Faturado', 1);

        $resposta = $this->api->chamar('POST', "/os/{$os}/produtos", $token, ['produto_id' => $this->produto(10), 'quantidade' => 1]);

        $this->assertSame(403, $resposta->status, json_encode($resposta->corpo));
        $this->assertSame('os_fechada', $resposta->corpo['codigo']);
        $this->assertSame(0, $this->db->count_all('produtos_os'));
    }

    public function testSemPermissaoDeEditarOsNadaMuda(): void
    {
        $this->api->cliente('Ana', 'ana@x.com');
        $token = $this->api->tokenDeUsuario(['vOs']);
        $os = $this->os();

        $this->assertSame(403, $this->api->chamar('PATCH', "/os/{$os}", $token, ['status' => 'Cancelado'])->status);
        $this->assertSame(OsStatusTabela::id('Aberto'), (int) $this->db->where('idOs', $os)->get('os')->row()->status_id);
    }

    public function testIncluirProdutoSemSaldoERecusado(): void
    {
        $this->api->cliente('Ana', 'ana@x.com');
        $token = $this->api->tokenDeUsuario(['vOs', 'eOs']);
        $os = $this->os();
        $produto = $this->produto(1);

        $resposta = $this->api->chamar('POST', "/os/{$os}/produtos", $token, ['produto_id' => $produto, 'quantidade' => 2]);

        $this->assertSame(422, $resposta->status, json_encode($resposta->corpo));
        $this->assertSame(1, $this->estoque($produto));
        $this->assertSame(0, $this->db->count_all('produtos_os'), 'A transação desfaz a inclusão.');
    }

    public function testReabrirOsCanceladaDebitaComoNoPainelMesmoSemSaldo(): void
    {
        $this->api->cliente('Ana', 'ana@x.com');
        $token = $this->api->tokenDeUsuario(['vOs', 'eOs']);
        $this->api->configurar('control_editos', '1');
        $os = $this->os('Cancelado');
        $produto = $this->produto(0);
        $this->db->insert('produtos_os', ['os_id' => $os, 'produtos_id' => $produto, 'quantidade' => 2, 'preco' => 100, 'subTotal' => 200]);

        $resposta = $this->api->chamar('PATCH', "/os/{$os}", $token, ['status' => 'Aberto']);

        $this->assertSame(200, $resposta->status, json_encode($resposta->corpo));
        $this->assertSame(-2, $this->estoque($produto), 'Igual ao Os::editar do painel.');
    }

    public function testReabrirVendaCanceladaDebitaComoNoPainel(): void
    {
        $this->api->cliente('Ana', 'ana@x.com');
        $token = $this->api->tokenDeUsuario(['vVenda', 'eVenda']);
        $this->api->configurar('control_edit_vendas', '1');
        $this->db->insert('vendas', ['clientes_id' => 1, 'usuarios_id' => 1, 'status' => 'Cancelado', 'dataVenda' => '2026-11-01']);
        $venda = (int) $this->db->insert_id();
        $produto = $this->produto(1);
        $this->db->insert('itens_de_vendas', ['vendas_id' => $venda, 'produtos_id' => $produto, 'quantidade' => 3, 'preco' => 100, 'subTotal' => 300]);

        $resposta = $this->api->chamar('PATCH', "/vendas/{$venda}", $token, ['status' => 'Aberto']);

        $this->assertSame(200, $resposta->status, json_encode($resposta->corpo));
        $this->assertSame(-2, $this->estoque($produto));
    }

    // --- Usuários --------------------------------------------------------

    public function testOperadorNaoCriaUsuarioEmGrupoMaiorQueOSeu(): void
    {
        $grupoDoOperador = ApiTabelas::grupo($this->db, 'Operador', ['vUsuario', 'cUsuario', 'vOs']);
        $grupoMaior = ApiTabelas::grupo($this->db, 'Gerente', ['vUsuario', 'cUsuario', 'vOs', 'dOs', 'cSistema']);
        $operador = ApiTabelas::usuario($this->db, 'op@x.com', $grupoDoOperador);
        $token = $this->api->token('usuario', $operador);

        $resposta = $this->api->chamar('POST', '/usuarios', $token, [
            'nome' => 'Novo', 'email' => 'novo@x.com', 'cpf' => '111.444.777-35', 'telefone' => '11999990000',
            'senha' => 'senha-muito-forte-1', 'grupo_id' => $grupoMaior,
        ]);

        $this->assertSame(403, $resposta->status, json_encode($resposta->corpo));
        $this->assertSame('fora_do_alcance', $resposta->corpo['codigo']);
        $this->assertSame(0, $this->db->where('email', 'novo@x.com')->count_all_results('usuarios'));
    }

    public function testOperadorNaoTrocaOProprioGrupo(): void
    {
        $grupo = ApiTabelas::grupo($this->db, 'Operador', ['vUsuario', 'eUsuario']);
        $operador = ApiTabelas::usuario($this->db, 'op@x.com', $grupo);
        $outro = ApiTabelas::grupo($this->db, 'Outro', ['vUsuario']);

        $resposta = $this->api->chamar('PATCH', "/usuarios/{$operador}", $this->api->token('usuario', $operador), ['grupo_id' => $outro]);

        $this->assertSame(403, $resposta->status, json_encode($resposta->corpo));
        $this->assertSame($grupo, (int) $this->db->where('idUsuarios', $operador)->get('usuarios')->row()->permissoes_id);
    }

    // --- PATCH valida o que foi enviado ----------------------------------

    public function testPatchDeServicoNaoAceitaNomeVazioNemPrecoNulo(): void
    {
        $token = $this->api->tokenDeUsuario(['vServico', 'eServico']);
        $this->db->insert('servicos', ['nome' => 'Troca de tela', 'preco' => 80, 'descricao' => '']);
        $id = (int) $this->db->insert_id();

        $this->assertSame(422, $this->api->chamar('PATCH', "/servicos/{$id}", $token, ['nome' => ''])->status);
        $this->assertSame(422, $this->api->chamar('PATCH', "/servicos/{$id}", $token, ['preco' => null])->status);
        $this->assertSame('Troca de tela', $this->db->where('idServicos', $id)->get('servicos')->row()->nome);

        $ok = $this->api->chamar('PATCH', "/servicos/{$id}", $token, ['descricao' => 'Com película']);
        $this->assertSame(200, $ok->status, json_encode($ok->corpo));
    }

    public function testPatchDeGarantiaNaoAceitaTextoVazio(): void
    {
        $token = $this->api->tokenDeUsuario(['vGarantia', 'eGarantia']);
        $this->db->insert('garantias', ['refGarantia' => 'Padrão', 'textoGarantia' => '90 dias', 'dataGarantia' => '2026-01-01', 'usuarios_id' => 1]);
        $id = (int) $this->db->insert_id();

        $resposta = $this->api->chamar('PATCH', "/garantias/{$id}", $token, ['texto' => '']);

        $this->assertSame(422, $resposta->status, json_encode($resposta->corpo));
        $this->assertSame('90 dias', $this->db->where('idGarantias', $id)->get('garantias')->row()->textoGarantia);
    }

    // --- Emitente --------------------------------------------------------

    public function testEmitenteSoParaQuemVeOsVendasOuEditaOEmitente(): void
    {
        $this->db->insert('emitente', ['nome' => 'Oficina', 'cnpj' => '11.222.333/0001-81', 'email' => 'o@x.com']);

        $this->assertSame(403, $this->api->chamar('GET', '/emitente', $this->api->tokenDeUsuario(['vCliente'], 'a@x.com'))->status);
        $this->assertSame(200, $this->api->chamar('GET', '/emitente', $this->api->tokenDeUsuario(['vOs'], 'b@x.com'))->status);
        $this->assertSame(200, $this->api->chamar('GET', '/emitente', $this->api->tokenDeUsuario(['cEmitente'], 'c@x.com'))->status);
    }

    // --- Financeiro ------------------------------------------------------

    public function testLancamentoParceladoDevolveSoAsParcelasCriadas(): void
    {
        $token = $this->api->tokenDeUsuario(['vLancamento', 'aLancamento']);
        $this->db->insert('lancamentos', ['descricao' => 'De outra pessoa', 'valor' => 10, 'tipo' => 'receita', 'usuarios_id' => 99, 'data_vencimento' => '2026-12-01']);

        $resposta = $this->api->chamar('POST', '/lancamentos', $token, [
            'tipo' => 'receita', 'descricao' => 'Venda parcelada', 'cliente_fornecedor' => 'Ana', 'valor' => '300.00', 'data_vencimento' => '2026-12-10', 'parcelas' => 3,
        ]);

        $this->assertSame(201, $resposta->status, json_encode($resposta->corpo));
        $this->assertCount(3, $resposta->corpo['data']);
        $ids = array_column($resposta->corpo['data'], 'id');
        $this->assertNotContains(1, $ids);
        $this->assertStringEndsWith('/index.php/api/v2/lancamentos/' . $ids[0], $resposta->cabecalhos['Location'], 'Location com o index.php da instalação.');
    }

    // --- Status configuráveis ---------------------------------------------

    public function testStatusRenomeadoMantemARegraDaEtapa(): void
    {
        $this->api->cliente('Ana', 'ana@x.com');
        $token = $this->api->tokenDeUsuario(['vOs', 'eOs']);
        $this->db->where('id', OsStatusTabela::id('Cancelado'))->update('os_status', ['nome' => 'Desistência']);
        osStatusDefinir($this->db->order_by('ordem')->get('os_status')->result());
        try {
            $os = $this->os();
            $produto = $this->produto(5);
            $this->db->insert('produtos_os', ['os_id' => $os, 'produtos_id' => $produto, 'quantidade' => 2, 'preco' => 100, 'subTotal' => 200]);

            $resposta = $this->api->chamar('PATCH', "/os/{$os}", $token, ['status' => 'Desistência']);

            $this->assertSame(200, $resposta->status, json_encode($resposta->corpo));
            $this->assertSame('Desistência', $resposta->corpo['data']['status']);
            $this->assertSame(7, $this->estoque($produto), 'Entrar no status da etapa cancelada devolve o estoque, com outro nome.');
            $this->assertSame(403, $this->api->chamar('POST', "/os/{$os}/produtos", $token, ['produto_id' => $produto])->status, 'E a OS fica fechada.');
            $this->assertSame('api', $this->db->order_by('idHistorico', 'DESC')->get('os_historico')->row()->origem);
        } finally {
            osStatusDefinir(null);
        }
    }

    public function testStatusInativoNaoEntraEOsNovaNasceNoStatusInicial(): void
    {
        $this->api->cliente('Ana', 'ana@x.com');
        $token = $this->api->tokenDeUsuario(['vOs', 'aOs', 'eOs']);
        $this->db->where('nome', 'Aprovado')->update('os_status', ['ativo' => 0]);
        osStatusDefinir($this->db->order_by('ordem')->get('os_status')->result());
        try {
            $criada = $this->api->chamar('POST', '/os', $token, ['cliente_id' => 1, 'data_final' => '2026-12-31', 'descricao_produto' => 'Celular']);
            $this->assertSame(201, $criada->status, json_encode($criada->corpo));
            $this->assertSame('Aberto', $criada->corpo['data']['status'], 'Sem status, o status de uma OS nova.');

            $recusada = $this->api->chamar('PATCH', '/os/' . $criada->corpo['data']['id'], $token, ['status' => 'Aprovado']);
            $this->assertSame(422, $recusada->status);
            $this->assertArrayHasKey('status', $recusada->corpo['erros']);
        } finally {
            osStatusDefinir(null);
        }
    }

    public function testExcluirOsNoCancelamentoRenomeadoNaoDevolveOEstoqueDeNovo(): void
    {
        $this->api->cliente('Ana', 'ana@x.com');
        $token = $this->api->tokenDeUsuario(['vOs', 'dOs']);
        $this->db->where('id', OsStatusTabela::id('Cancelado'))->update('os_status', ['nome' => 'Desistência']);
        osStatusDefinir($this->db->order_by('ordem')->get('os_status')->result());
        try {
            $produto = $this->produto(7);
            $cancelada = $this->os('Cancelado');
            $aberta = $this->os();
            // Na cancelada o estoque já voltou; na aberta, ainda está na OS.
            $this->db->insert_batch('produtos_os', [
                ['os_id' => $cancelada, 'produtos_id' => $produto, 'quantidade' => 2, 'preco' => 100, 'subTotal' => 200],
                ['os_id' => $aberta, 'produtos_id' => $produto, 'quantidade' => 1, 'preco' => 100, 'subTotal' => 100],
            ]);

            $this->assertSame(204, $this->api->chamar('DELETE', "/os/{$cancelada}", $token)->status);
            $this->assertSame(7, $this->estoque($produto), 'OS em "Desistência" (etapa cancelada): o estoque já tinha voltado.');

            $this->assertSame(204, $this->api->chamar('DELETE', "/os/{$aberta}", $token)->status);
            $this->assertSame(8, $this->estoque($produto));
        } finally {
            osStatusDefinir(null);
        }
    }
}
