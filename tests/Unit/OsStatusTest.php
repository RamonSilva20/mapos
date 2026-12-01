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

    public function testStatusInicialNaoAceitaEtapaFaturadaNemCancelada(): void
    {
        $this->assertSame(3, osStatusInicialId(8), 'Faturado configurado como inicial: vale o primeiro ativo da etapa aberta.');
        $this->assertSame(3, osStatusInicialId(9));
        $this->assertSame(1, osStatusInicialId(1), 'Orçamento pode ser o status de uma OS nova.');
    }

    public function testDesfaturarVoltaAoStatusDeAntesSoSeNaoMudouDepois(): void
    {
        $faturamento = (object) ['origem' => 'faturamento', 'status_anterior_id' => 5, 'status_novo_id' => 8];

        $this->assertSame(5, osStatusAoDesfaturar(8, $faturamento), 'Faturou de Em Andamento: volta para Em Andamento.');
        $this->assertSame(7, osStatusAoDesfaturar(8, (object) ['origem' => 'painel', 'status_anterior_id' => 8, 'status_novo_id' => 8]), 'Mudou depois, mas ainda num status da etapa faturada: Finalizado, como na v5.');
        $this->assertSame(6, osStatusAoDesfaturar(6, (object) ['origem' => 'painel', 'status_anterior_id' => 8, 'status_novo_id' => 6]), 'Mudou depois do Faturar: fica onde está.');
        $this->assertSame(7, osStatusAoDesfaturar(8, null), 'Sem histórico (OS da v5): Finalizado.');
        $this->assertSame(7, osStatusAoDesfaturar(7, null), 'Faturar configurado para Finalizado sem mudar o status: continua Finalizado.');
        $this->assertSame(3, osStatusAoDesfaturar(7, (object) ['origem' => 'faturamento', 'status_anterior_id' => 3, 'status_novo_id' => 7]));
    }

    public function testDesfaturarSemFinalizadaAtivaVaiParaOInicial(): void
    {
        osStatusDefinir([
            ['id' => 3, 'nome' => 'Aberto', 'etapa' => 'aberta', 'cor' => 'success', 'ordem' => 1],
            ['id' => 7, 'nome' => 'Finalizado', 'etapa' => 'finalizada', 'cor' => 'azulescuro', 'ordem' => 2, 'ativo' => 0],
            ['id' => 8, 'nome' => 'Faturado', 'etapa' => 'faturada', 'cor' => 'roxo', 'ordem' => 3],
        ]);

        $this->assertSame(3, osStatusAoDesfaturar(8, null));
    }

    public function testTagFaturadaSoQuandoOStatusNaoDizIsso(): void
    {
        $this->assertSame(['label' => 'Faturada', 'variant' => 'roxo'], osFaturadaPill((object) ['status_id' => 7, 'faturado' => 1]));
        $this->assertNull(osFaturadaPill((object) ['status_id' => 8, 'faturado' => 1]), 'Faturado já diz que está faturada.');
        $this->assertNull(osFaturadaPill((object) ['status_id' => 7, 'faturado' => 0]));
    }

    public function testValidarRegras(): void
    {
        $this->assertSame([], osStatusValidarRegras(1, 7));
        $this->assertSame(['os_status_inicial', 'os_status_faturar'], array_keys(osStatusValidarRegras(8, 9)));
        $this->assertSame(['os_status_faturar'], array_keys(osStatusValidarRegras(3, 2)), 'Negociação é da etapa orçamento.');
        $this->assertSame(['os_status_inicial'], array_keys(osStatusValidarRegras('abc', 8)));
        $this->assertArrayNotHasKey(8, osStatusOpcoesDaRegra(OS_STATUS_INICIAL_RECUSADAS));
        $this->assertSame('Finalizado (Finalizada)', osStatusOpcoesDaRegra(OS_STATUS_FATURAR_RECUSADAS)[7]);
    }

    public function testTextoDaAuditoriaNuncaPassaDeCemCaracteres(): void
    {
        $this->assertSame('Moveu o status de OS ID 3 para cima (Aberto)', osStatusAuditoriaTexto('Moveu o status de OS ID 3 para cima', ' (Aberto)'));
        $this->assertSame('Sem acessório', osStatusAuditoriaTexto('Sem acessório'));

        // O acessório é cortado com reticências, o principal fica inteiro.
        $principal = 'Mudou ' . str_repeat('ã', 60);
        $texto = osStatusAuditoriaTexto($principal, ' (' . str_repeat('é', 45) . ')');
        $this->assertSame(100, mb_strlen($texto), 'Conta caracteres, não bytes.');
        $this->assertStringStartsWith($principal . ' (éé', $texto);
        $this->assertStringEndsWith('é…', $texto);

        // Sem espaço útil para o acessório, ele sai por inteiro em vez de sobrar um toco.
        $this->assertSame($principal . str_repeat('x', 31), osStatusAuditoriaTexto($principal . str_repeat('x', 31), ' (Aberto)'));

        // Último recurso: um principal fora do limite (não acontece com dados validados) ainda cabe na coluna.
        $longo = osStatusAuditoriaTexto(str_repeat('ç', 150), ' (Aberto)');
        $this->assertSame(100, mb_strlen($longo));
        $this->assertStringEndsWith('ç…', $longo);
    }
}
