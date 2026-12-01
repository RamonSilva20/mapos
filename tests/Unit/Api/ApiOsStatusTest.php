<?php

require_once dirname(__DIR__, 2) . '/Support/ApiCenario.php';

/**
 * Status da OS configuráveis pela API v2: status_id e etapa nas respostas,
 * filtros, o Faturar com o status configurado e a exclusão da fatura.
 */
final class ApiOsStatusTest extends MaposTestCase
{
    private ApiCenario $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new ApiCenario($this->db);
        $this->api->cliente('Ana', 'ana@x.com');
    }

    protected function tearDown(): void
    {
        osStatusDefinir(null);
        $this->api->encerrar();
        parent::tearDown();
    }

    private function os(string $status, int $faturado = 0): int
    {
        $this->db->insert('os', ['clientes_id' => 1, 'usuarios_id' => 1, 'status_id' => OsStatusTabela::id($status), 'faturado' => $faturado, 'dataInicial' => '2026-11-01', 'dataFinal' => '2026-11-10', 'descricaoProduto' => 'Celular']);
        $id = (int) $this->db->insert_id();
        $this->db->insert('produtos', ['descricao' => 'Tela', 'precoVenda' => 100, 'precoCompra' => 50, 'estoque' => 5, 'unidade' => 'UN']);
        $this->db->insert('produtos_os', ['os_id' => $id, 'produtos_id' => (int) $this->db->insert_id(), 'quantidade' => 1, 'preco' => 100, 'subTotal' => 100]);

        return $id;
    }

    private function faturar(string $token, int $os): object
    {
        return $this->api->chamar('POST', "/os/{$os}/faturar", $token, ['descricao' => "Fatura da OS #{$os}", 'vencimento' => '2026-12-10', 'forma_pagamento' => 'Pix']);
    }

    private function statusDaOs(int $os): int
    {
        return (int) $this->db->where('idOs', $os)->get('os')->row()->status_id;
    }

    private function ultimaOrigem(int $os): string
    {
        return (string) $this->db->where('os_id', $os)->order_by('idHistorico', 'DESC')->get('os_historico', 1)->row()->origem;
    }

    public function testFaturarParaFinalizadoEExcluirAFaturaVoltaAoStatusDeAntes(): void
    {
        $this->api->configurar('os_status_faturar', (string) OsStatusTabela::id('Finalizado'));
        $token = $this->api->tokenDeUsuario(['vOs', 'eOs', 'dLancamento', 'vLancamento']);
        $os = $this->os('Em Andamento');

        $faturada = $this->faturar($token, $os);

        $this->assertSame(200, $faturada->status, json_encode($faturada->corpo));
        $this->assertSame(['Finalizado', 'finalizada', true, false], [$faturada->corpo['data']['status'], $faturada->corpo['data']['etapa'], $faturada->corpo['data']['faturado'], $faturada->corpo['data']['editavel']], 'Faturada em Finalizado continua fechada.');
        $this->assertSame('faturamento', $this->ultimaOrigem($os));

        $this->assertSame(204, $this->api->chamar('DELETE', '/lancamentos/' . $faturada->corpo['data']['lancamento_id'], $token)->status);

        $this->assertSame(OsStatusTabela::id('Em Andamento'), $this->statusDaOs($os));
        $this->assertSame(0, (int) $this->db->where('idOs', $os)->get('os')->row()->faturado);
        $this->assertSame('fatura_excluida', $this->ultimaOrigem($os));
    }

    public function testExcluirAFaturaDepoisDeMudarOStatusMantemOStatus(): void
    {
        $token = $this->api->tokenDeUsuario(['vOs', 'eOs', 'dLancamento', 'vLancamento']);
        $os = $this->os('Aberto');
        $lancamento = $this->faturar($token, $os)->corpo['data']['lancamento_id'];
        $this->assertSame(OsStatusTabela::id('Faturado'), $this->statusDaOs($os), 'Sem configuração: Faturado, como na v5.');

        // Depois do Faturar, alguém passou a OS para Finalizado.
        $this->db->insert('os_historico', ['os_id' => $os, 'status_anterior_id' => OsStatusTabela::id('Faturado'), 'status_novo_id' => OsStatusTabela::id('Finalizado'), 'usuarios_id' => 1, 'data_hora' => '2026-12-02 10:00:00', 'origem' => 'painel']);
        $this->db->where('idOs', $os)->update('os', ['status_id' => OsStatusTabela::id('Finalizado')]);

        $this->assertSame(204, $this->api->chamar('DELETE', "/lancamentos/{$lancamento}", $token)->status);

        $this->assertSame(OsStatusTabela::id('Finalizado'), $this->statusDaOs($os));
    }

    public function testOpcoesTrazemEtapaERegrasEOsFiltrosPorEtapaEId(): void
    {
        $token = $this->api->tokenDeUsuario(['vOs']);
        $cancelada = $this->os('Cancelado');
        $aberta = $this->os('Aberto');

        $opcoes = $this->api->chamar('GET', '/os/opcoes', $token)->corpo['data'];
        $this->assertSame(['id' => 9, 'nome' => 'Cancelado', 'etapa' => 'cancelada', 'cor' => 'danger', 'ativo' => true, 'listar' => true], $opcoes['status'][8]);
        $this->assertSame([3, 8], [$opcoes['status_inicial_id'], $opcoes['status_faturar_id']]);

        $porEtapa = $this->api->chamar('GET', '/os?etapa=cancelada', $token)->corpo['data'];
        $this->assertSame([$cancelada], array_column($porEtapa, 'id'));
        $this->assertSame(['status_id' => 9, 'etapa' => 'cancelada'], array_intersect_key($porEtapa[0], ['status_id' => 0, 'etapa' => 0]));

        $this->assertSame([$aberta], array_column($this->api->chamar('GET', '/os?status_id=3', $token)->corpo['data'], 'id'));
        $this->assertSame(422, $this->api->chamar('GET', '/os?etapa=inventada', $token)->status);
    }

    public function testCriaEAlteraPeloIdDoStatus(): void
    {
        $token = $this->api->tokenDeUsuario(['vOs', 'aOs', 'eOs']);
        $this->db->where('id', OsStatusTabela::id('Negociação'))->update('os_status', ['ativo' => 0]);
        osStatusDefinir($this->db->order_by('ordem')->get('os_status')->result());

        $criada = $this->api->chamar('POST', '/os', $token, ['cliente_id' => 1, 'data_final' => '2026-12-31', 'status_id' => 4, 'status' => 'Aberto']);
        $this->assertSame(201, $criada->status, json_encode($criada->corpo));
        $this->assertSame(['Aprovado', 4], [$criada->corpo['data']['status'], $criada->corpo['data']['status_id']], 'status_id tem preferência sobre o nome.');

        $id = $criada->corpo['data']['id'];
        $inativo = $this->api->chamar('PATCH', "/os/{$id}", $token, ['status_id' => OsStatusTabela::id('Negociação')]);
        $this->assertSame(422, $inativo->status);
        $this->assertArrayHasKey('status_id', $inativo->corpo['erros']);

        $alterada = $this->api->chamar('PATCH', "/os/{$id}", $token, ['status' => 'Em Andamento']);
        $this->assertSame(5, $alterada->corpo['data']['status_id'], 'Só o nome, sem status_id: vale o nome.');

        $historico = $this->api->chamar('GET', "/os/{$id}", $token)->corpo['data']['historico'][0];
        $this->assertSame(['status_anterior_id' => 4, 'status_novo_id' => 5, 'origem' => 'api'], array_intersect_key($historico, ['status_anterior_id' => 0, 'status_novo_id' => 0, 'origem' => 0]));
    }
}
