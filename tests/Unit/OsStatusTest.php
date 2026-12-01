<?php

require_once APPPATH . 'models/Os_model.php';

/**
 * Status da OS configuráveis (os_status_helper.php): a lista vem do cadastro
 * e as regras leem a etapa, então renomear um status não muda o que ele faz.
 */
final class OsStatusTest extends MaposTestCase
{
    protected function tearDown(): void
    {
        osStatusDefinir(null);
        parent::tearDown();
    }

    /** Cadastro com os status da v5 renomeados e um inativo. */
    private function cadastroRenomeado(): void
    {
        osStatusDefinir([
            ['id' => 3, 'nome' => 'Recebida', 'etapa' => 'aberta', 'cor' => 'success', 'ordem' => 1],
            ['id' => 5, 'nome' => 'Na bancada', 'etapa' => 'em_andamento', 'cor' => 'progress', 'ordem' => 2],
            ['id' => 7, 'nome' => 'Pronta para retirar', 'etapa' => 'finalizada', 'cor' => 'azulescuro', 'ordem' => 3],
            ['id' => 8, 'nome' => 'Concluída', 'etapa' => 'faturada', 'cor' => 'roxo', 'ordem' => 4],
            ['id' => 9, 'nome' => 'Desistência', 'etapa' => 'cancelada', 'cor' => 'danger', 'ordem' => 5],
            ['id' => 4, 'nome' => 'Aprovado', 'etapa' => 'aberta', 'cor' => 'info', 'ordem' => 6, 'ativo' => 0],
        ]);
    }

    public function testSemCadastroValeAListaDaV5(): void
    {
        $this->assertSame(array_column(OS_STATUS_PADRAO, 'nome'), array_map(static fn (object $s): string => $s->nome, osStatusLista()));
        $this->assertSame('faturada', osStatusPorNome('Faturado')->etapa);
        $this->assertSame(3, osStatusInicialId(), 'Sem configuração: Aberto.');
        $this->assertSame(8, osStatusFaturarId(), 'Sem configuração: Faturado.');
    }

    public function testRegrasPelaEtapaComOsStatusRenomeados(): void
    {
        $this->cadastroRenomeado();

        $concluida = (object) ['status_id' => 8, 'faturado' => 0];
        $desistencia = (object) ['status_id' => 9, 'faturado' => 0];
        $pronta = (object) ['status_id' => 7, 'faturado' => 0];
        $recebida = (object) ['status_id' => 3, 'faturado' => 0];

        $this->assertTrue(osFechada($concluida), '"Concluída" é da etapa faturada: OS fechada.');
        $this->assertTrue(osFechada($desistencia));
        $this->assertFalse(osFechada($pronta));
        $this->assertTrue(osFechada((object) ['status_id' => 3, 'faturado' => 1]), 'Faturada com o Faturar indo para outro status: continua fechada.');

        $this->assertTrue(osCancelada($desistencia));
        $this->assertSame('+', osMudancaDeEstoque(osEtapa($recebida), osEtapa($desistencia)), 'Entrar em "Desistência" devolve o estoque.');
        $this->assertSame('-', osMudancaDeEstoque('cancelada', 'aberta'));
        $this->assertNull(osMudancaDeEstoque('aberta', 'finalizada'));

        $this->assertTrue(osGarantiaConta($pronta));
        $this->assertFalse(osGarantiaConta($recebida));

        $this->assertTrue(osEmAndamentoParaOCliente('orcamento'), 'Como na v5, o orçamento conta como em andamento para o cliente.');
        $this->assertFalse(osEmAndamentoParaOCliente('faturada'));
    }

    public function testAEtapaDaLinhaVemAntesDoCadastro(): void
    {
        $this->cadastroRenomeado();

        // O JOIN traz status_etapa: ela vale mesmo que o cadastro em memória
        // diga outra coisa (cron, fila de e-mail, CLI).
        $this->assertSame('cancelada', osEtapa((object) ['status_id' => 3, 'status_etapa' => 'cancelada']));
        $this->assertSame('aberta', osEtapa((object) ['status_id' => 3]));
        $this->assertSame('aberta', osEtapa((object) ['status' => 'Recebida']));
        $this->assertNull(osEtapa((object) ['status' => 'Inexistente']));
    }

    public function testOpcoesSoComAtivosMasMantemOAtualDaOs(): void
    {
        $this->cadastroRenomeado();

        $this->assertSame(['3' => 'Recebida', '5' => 'Na bancada', '7' => 'Pronta para retirar', '8' => 'Concluída', '9' => 'Desistência'], array_map('strval', osStatusOpcoes()));
        $this->assertArrayHasKey('4', osStatusOpcoes(4), 'A OS que está num status inativo não perde o status no select.');
        $this->assertSame('Aprovado (inativo)', osStatusOpcoesDoFiltro()['4'], 'O filtro mostra todos, para achar OS antigas.');
    }

    public function testInicialEFaturarIgnoramConfiguracaoInvalida(): void
    {
        $this->cadastroRenomeado();

        $this->assertSame(5, osStatusInicialId(5));
        $this->assertSame(3, osStatusInicialId(4), 'Configurado um inativo: o primeiro ativo da etapa aberta.');
        $this->assertSame(3, osStatusInicialId(999));

        $this->assertSame(7, osStatusFaturarId(7), 'O usuário escolheu faturar para "Pronta para retirar" (finalizada).');
        $this->assertSame(8, osStatusFaturarId(9), 'Etapa cancelada não vale para o Faturar.');
        $this->assertSame(8, osStatusFaturarId(null));
    }

    public function testCadastroOrdenaPelaOrdemEDepoisPeloId(): void
    {
        osStatusDefinir([
            ['id' => 2, 'nome' => 'B', 'etapa' => 'aberta', 'cor' => 'info', 'ordem' => 1],
            ['id' => 1, 'nome' => 'A', 'etapa' => 'aberta', 'cor' => 'info', 'ordem' => 1],
            ['id' => 3, 'nome' => 'C', 'etapa' => 'inventada', 'cor' => 'primary', 'ordem' => 0],
        ]);

        $this->assertSame(['C', 'A', 'B'], array_map(static fn (object $s): string => $s->nome, osStatusLista()));
        $this->assertSame('aberta', osStatusPorNome('C')->etapa, 'Etapa desconhecida vira aberta.');
        $this->assertSame('neutral', osStatusPorNome('C')->cor, 'Cor fora da lista (nem a de ação) vira neutral.');
    }

    public function testModelLeAEtapaDoBancoAoConferirSeAOsEstaFechada(): void
    {
        $this->db->query('CREATE TABLE clientes (idClientes INTEGER PRIMARY KEY AUTOINCREMENT, nomeCliente TEXT, celular TEXT, telefone TEXT, contato TEXT)');
        $this->db->query('CREATE TABLE usuarios (idUsuarios INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT, telefone TEXT, email TEXT)');
        $this->db->query('CREATE TABLE garantias (idGarantias INTEGER PRIMARY KEY AUTOINCREMENT, refGarantia TEXT, textoGarantia TEXT)');
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER, usuarios_id INTEGER, garantias_id INTEGER, status_id INTEGER, faturado INTEGER DEFAULT 0)');
        OsStatusTabela::criar($this->db);
        $this->db->query("INSERT INTO clientes (nomeCliente) VALUES ('Ana')");
        $this->db->query("INSERT INTO usuarios (nome) VALUES ('Técnico')");
        $this->db->query('INSERT INTO os (clientes_id, usuarios_id, status_id) VALUES (1, 1, 8)');
        // O usuário renomeou "Faturado".
        $this->db->query("UPDATE os_status SET nome = 'Concluída' WHERE id = 8");

        $model = $this->makeInstance(Os_model::class);
        $model->db = $this->db;
        $os = $model->getById(1);

        $this->assertSame('Concluída', $os->status);
        $this->assertSame('faturada', $os->status_etapa);
        $this->assertTrue(osFechada($os));
        $this->assertFalse(osEditavel($os, true, false));
        $this->assertTrue(osEditavel($os, true, true), 'Com control_editos ligado, edita.');
    }

    public function testLerOCadastroNoMeioDeUmaConsultaNaoMexeNela(): void
    {
        OsStatusTabela::criar($this->db);
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER, status_id INTEGER)');
        $this->db->insert_batch('os', [['clientes_id' => 1, 'status_id' => 3], ['clientes_id' => 2, 'status_id' => 3]]);

        // Como no Conecte_model: o where do cliente já está montado quando a
        // lista de status carrega pela primeira vez.
        $this->db->where('clientes_id', 1);
        $status = osStatusLerTabela($this->db);
        $total = $this->db->count_all_results('os');

        $this->assertCount(9, $status, 'O where do chamador não vaza para a os_status.');
        $this->assertSame('Orçamento', $status[0]->nome);
        $this->assertSame(1, $total, 'E continua valendo para a consulta do chamador.');
    }
}
