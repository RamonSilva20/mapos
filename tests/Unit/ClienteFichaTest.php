<?php

use PHPUnit\Framework\Attributes\DataProvider;

require_once APPPATH . 'models/Clientes_model.php';

/**
 * Ficha do cliente (#2841): status em pill-status, formatação e as consultas
 * de OS e vendas do cliente.
 */
final class ClienteFichaTest extends MaposTestCase
{
    public static function statusDeOs(): array
    {
        return [
            ['Orçamento', 'neutral'], ['Negociação', 'warning'], ['Aberto', 'success'], ['Aprovado', 'info'],
            ['Em Andamento', 'progress'], ['Aguardando Peças', 'warning'], ['Finalizado', 'azulescuro'],
            ['Faturado', 'roxo'], ['Cancelado', 'danger'],
        ];
    }

    #[DataProvider('statusDeOs')]
    public function testStatusDaOsViraPillComAPalavra(string $status, string $variante): void
    {
        $this->assertSame(['label' => $status, 'variant' => $variante], osStatusPill($status));
    }

    public function testStatusDesconhecidoOuVazio(): void
    {
        $this->assertSame(['label' => 'Garantia', 'variant' => 'neutral'], osStatusPill('Garantia'));
        $this->assertSame(['label' => 'Sem status', 'variant' => 'neutral'], osStatusPill(null));
        // Nenhum status usa 'primary' (a cor de ação da marca); as cores por
        // status (#3044) são variantes próprias (azulescuro, roxo).
        $this->assertNotContains('primary', OS_STATUS_CORES);
        $this->assertNotContains('primary', VENDA_STATUS_VARIANTES);
        $this->assertSame(['label' => 'Pronta', 'variant' => 'info'], osStatusPill('Pronta', 'info'), 'Com a cor da linha (JOIN), sem busca.');
        $this->assertSame('neutral', osStatusPill('Aberto', 'primary')['variant'], 'Cor fora da lista vira neutral.');
    }

    public function testVendaFaturadaDinheiroEData(): void
    {
        $this->assertSame('success', vendaFaturadaPill('1')['variant']);
        $this->assertSame('Em aberto', vendaFaturadaPill(0)['label']);
        $this->assertSame('R$ 1.234,50', dinheiro('1234.5'));
        $this->assertSame('R$ 0,00', dinheiro(null));
        $this->assertSame('08/10/2026', dataBr('2026-10-08'));
        $this->assertSame('08/10/2026', dataBr('2026-10-08 14:00:00'));
        $this->assertSame('', dataBr('0000-00-00'));
        $this->assertSame('', dataBr(null));
    }

    public function testOsEVendasDoCliente(): void
    {
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER, status TEXT)');
        $this->db->query('CREATE TABLE vendas (idVendas INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER)');
        foreach ([1, 1, 2, 1] as $cliente) {
            $this->db->query('INSERT INTO os (clientes_id, status) VALUES (?, ?)', [$cliente, 'Aberto']);
            $this->db->query('INSERT INTO vendas (clientes_id) VALUES (?)', [$cliente]);
        }
        OsStatusTabela::converter($this->db);

        $model = $this->makeInstance(Clientes_model::class);
        $this->setPrivateProperty($model, 'db', $this->db);

        $this->assertSame(3, $model->contarOsDoCliente(1));
        $this->assertSame(1, $model->contarVendasDoCliente(2));
        $this->assertSame([4, 2], array_map('intval', array_column($model->osDoCliente(1, 2), 'idOs')));
        $this->assertSame([4, 2, 1], array_map('intval', array_column($model->vendasDoCliente(1, 10), 'idVendas')));
        // Segunda página e página além do total.
        $this->assertSame([1], array_map('intval', array_column($model->osDoCliente(1, 2, 2), 'idOs')));
        $this->assertSame([], $model->osDoCliente(1, 2, 10));
        $this->assertSame([1], array_map('intval', array_column($model->vendasDoCliente(1, 2, 2), 'idVendas')));
    }

    /** O offset vai em ?inicio=, junto da aba, porque o segmento 3 da URL é o id do cliente. */
    public function testPaginacaoDaFichaMantemAAba(): void
    {
        $props = paginacaoProps([
            'base_url' => 'http://mapos.test/index.php/clientes/visualizar/5',
            'total_rows' => 45,
            'per_page' => 20,
            'offset' => 20,
            'query_string' => 'inicio',
            'params' => ['aba' => 'os'],
        ]);

        $this->assertSame(3, $props['total_pages']);
        $this->assertSame(2, $props['current']);
        $this->assertSame('http://mapos.test/index.php/clientes/visualizar/5?aba=os&inicio={offset}', $props['url']);
    }

    /**
     * As ações da aba de vendas seguem as permissões de vendas (a v4 conferia
     * vOs/eOs), e a aba vem de uma lista fechada.
     */
    public function testFichaUsaAsPermissoesCertas(): void
    {
        $codigo = (string) file_get_contents(APPPATH . 'controllers/Clientes.php');
        preg_match('/public function visualizar\(\).*?\n    }\n/s', $codigo, $trecho);

        $this->assertNotEmpty($trecho);
        $this->assertStringContainsString("'ver_venda' => \$this->permite('vVenda')", $trecho[0]);
        $this->assertStringContainsString("'editar_venda' => \$this->permite('eVenda')", $trecho[0]);
        $this->assertStringContainsString("['aba' => ['dados', 'os', 'vendas']]", $trecho[0]);
    }
}
