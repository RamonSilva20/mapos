<?php

require_once APPPATH . 'database/migrations/20261201000000_create_os_status.php';

/**
 * Migration create_os_status no SQLite (a parte de dados; FK, NOT NULL e
 * collation são do MySQL e foram conferidos num banco real).
 */
final class OsStatusMigracaoTest extends MaposTestCase
{
    private function migration(): Migration_create_os_status
    {
        $migration = new class() extends Migration_create_os_status {
            public $dbforge;
        };
        $migration->db = $this->db;
        $migration->dbforge = new class($this->db) {
            public function __construct(private $db)
            {
            }

            public function add_column($tabela, array $campos)
            {
                foreach ($campos as $nome => $def) {
                    $tipo = $def['type'] === 'INT' ? 'INTEGER' : "VARCHAR({$def['constraint']})";
                    $this->db->query("ALTER TABLE {$tabela} ADD COLUMN {$nome} {$tipo} NULL");
                }
            }

            public function drop_column($tabela, $nome)
            {
                $this->db->query("ALTER TABLE {$tabela} DROP COLUMN {$nome}");
            }
        };

        return $migration;
    }

    private function bancoDaV5(?string $osStatusList = null): void
    {
        $this->db->query('CREATE TABLE configuracoes (idConfig INTEGER PRIMARY KEY AUTOINCREMENT, config VARCHAR(20) NOT NULL UNIQUE, valor TEXT NULL)');
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER, status VARCHAR(45) NULL, faturado INTEGER DEFAULT 0)');
        $this->db->query('CREATE TABLE os_historico (idHistorico INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER, status_anterior VARCHAR(45) NULL, status_novo VARCHAR(45), usuarios_id INTEGER, data_hora TEXT)');
        if ($osStatusList !== null) {
            $this->db->insert('configuracoes', ['config' => 'os_status_list', 'valor' => $osStatusList]);
        }
    }

    private function idDe(string $nome): int
    {
        return (int) $this->db->where('nome', $nome)->get('os_status')->row()->id;
    }

    public function testSemeiaOsNoveStatusDaV5ComEtapaCorEOrdem(): void
    {
        $this->bancoDaV5();

        $this->migration()->up();

        $status = $this->db->order_by('ordem')->get('os_status')->result();
        $this->assertSame(
            ['Orçamento', 'Negociação', 'Aberto', 'Aprovado', 'Em Andamento', 'Aguardando Peças', 'Finalizado', 'Faturado', 'Cancelado'],
            array_column($status, 'nome')
        );
        $this->assertSame(['orcamento', 'orcamento', 'aberta', 'aberta', 'em_andamento', 'aguardando', 'finalizada', 'faturada', 'cancelada'], array_column($status, 'etapa'));
        $this->assertSame('roxo', $status[7]->cor);
        $this->assertSame(array_map('strval', range(1, 9)), array_map('strval', array_column($status, 'id')), 'Ids iguais aos de OS_STATUS_PADRAO.');
        foreach (OS_STATUS_PADRAO as $padrao) {
            $this->assertSame($padrao['id'], $this->idDe($padrao['nome']), $padrao['nome']);
            $this->assertSame($padrao['cor'], $this->db->where('id', $padrao['id'])->get('os_status')->row()->cor);
        }
    }

    public function testListarVemDoOsStatusListDaV5(): void
    {
        $this->bancoDaV5(json_encode(['Aberto', 'Em Andamento']));
        $this->db->insert('os', ['status' => 'Em garantia']);

        $this->migration()->up();

        $listados = array_column($this->db->where('listar', 1)->order_by('ordem')->get('os_status')->result(), 'nome');
        $this->assertSame(['Aberto', 'Em Andamento'], $listados, 'O desconhecido também fica fora, como na v5.');
    }

    public function testCadaOsGanhaOIdDoSeuStatusEAColunaDeTextoSai(): void
    {
        $this->bancoDaV5();
        $this->db->insert_batch('os', [['status' => 'Aberto'], ['status' => 'Faturado'], ['status' => 'Cancelado']]);

        $this->migration()->up();

        $this->assertFalse($this->db->field_exists('status', 'os'));
        $ids = array_map('intval', array_column($this->db->order_by('idOs')->get('os')->result(), 'status_id'));
        $this->assertSame([$this->idDe('Aberto'), $this->idDe('Faturado'), $this->idDe('Cancelado')], $ids);
    }

    public function testNomeDesconhecidoOuVazioViraStatusInativoSemPerderAOs(): void
    {
        $this->bancoDaV5();
        $this->db->insert_batch('os', [['status' => 'Em garantia'], ['status' => ''], ['status' => null], ['status' => 'Aberto']]);

        $this->migration()->up();

        $garantia = $this->db->where('nome', 'Em garantia')->get('os_status')->row();
        $this->assertSame(0, (int) $garantia->ativo);
        $this->assertSame('aberta', $garantia->etapa);
        $this->assertSame('neutral', $garantia->cor);
        $semStatus = $this->idDe('Sem status');
        $this->assertSame([(int) $garantia->id, $semStatus, $semStatus, $this->idDe('Aberto')], array_map('intval', array_column($this->db->order_by('idOs')->get('os')->result(), 'status_id')));
        $this->assertSame(11, $this->db->count_all('os_status'));
    }

    public function testHistoricoGanhaIdsEOrigemEPerdeOsOrfaos(): void
    {
        $this->bancoDaV5();
        $this->db->insert('os', ['status' => 'Faturado']);
        $this->db->insert_batch('os_historico', [
            ['os_id' => 1, 'status_anterior' => null, 'status_novo' => 'Aberto', 'data_hora' => '2026-11-01 10:00:00'],
            ['os_id' => 1, 'status_anterior' => 'Aberto', 'status_novo' => 'Faturado', 'data_hora' => '2026-11-02 10:00:00'],
            ['os_id' => 99, 'status_anterior' => 'Aberto', 'status_novo' => 'Cancelado', 'data_hora' => '2026-11-03 10:00:00'],
            ['os_id' => 98, 'status_anterior' => null, 'status_novo' => 'Status de OS apagada', 'data_hora' => '2026-11-03 10:00:00'],
        ]);

        $this->migration()->up();

        $historico = $this->db->order_by('idHistorico')->get('os_historico')->result();
        $this->assertCount(2, $historico, 'O registro da OS 99 (apagada) saiu.');
        $this->assertNull($historico[0]->status_anterior_id, 'Criação: sem status anterior, e não vira "Sem status".');
        $this->assertSame($this->idDe('Aberto'), (int) $historico[0]->status_novo_id);
        $this->assertSame($this->idDe('Faturado'), (int) $historico[1]->status_novo_id);
        $this->assertSame(['painel', 'painel'], array_column($historico, 'origem'));
        $this->assertFalse($this->db->field_exists('status_novo', 'os_historico'));
        $this->assertSame(0, $this->db->where('nome', 'Sem status')->count_all_results('os_status'));
        $this->assertSame(0, $this->db->where('nome', 'Status de OS apagada')->count_all_results('os_status'), 'Nome que só existia em histórico órfão não vira status.');
    }

    public function testCriaAsConfiguracoesInicialEFaturarComIds(): void
    {
        $this->bancoDaV5();

        $this->migration()->up();

        $this->assertSame((string) $this->idDe('Aberto'), $this->db->where('config', 'os_status_inicial')->get('configuracoes')->row()->valor);
        $this->assertSame((string) $this->idDe('Faturado'), $this->db->where('config', 'os_status_faturar')->get('configuracoes')->row()->valor);
    }

    public function testRodaDeNovoSemDuplicarNada(): void
    {
        $this->bancoDaV5();
        $this->db->insert('os', ['status' => 'Aberto']);
        $migration = $this->migration();

        $migration->up();
        $migration->up();

        $this->assertSame(9, $this->db->count_all('os_status'));
        $this->assertSame(1, $this->db->where('config', 'os_status_inicial')->count_all_results('configuracoes'));
        $this->assertSame($this->idDe('Aberto'), (int) $this->db->get('os')->row()->status_id);
    }

    public function testDownVoltaOsNomesParaAsColunasDeTexto(): void
    {
        $this->bancoDaV5();
        $this->db->insert('os', ['status' => 'Aguardando Peças']);
        $this->db->insert('os_historico', ['os_id' => 1, 'status_anterior' => 'Aberto', 'status_novo' => 'Aguardando Peças', 'data_hora' => '2026-11-01 10:00:00']);
        $migration = $this->migration();
        $migration->up();

        $migration->down();

        $this->assertSame('Aguardando Peças', $this->db->get('os')->row()->status);
        $this->assertFalse($this->db->field_exists('status_id', 'os'));
        $historico = $this->db->get('os_historico')->row();
        $this->assertSame('Aberto', $historico->status_anterior);
        $this->assertSame('Aguardando Peças', $historico->status_novo);
        $this->assertSame(0, (int) $this->db->query("SELECT COUNT(*) AS n FROM sqlite_master WHERE type = 'table' AND name = 'os_status'")->row('n'), 'Tabela apagada (sem o cache do table_exists).');
        $this->assertSame(0, $this->db->where('config', 'os_status_inicial')->count_all_results('configuracoes'));
    }
}
