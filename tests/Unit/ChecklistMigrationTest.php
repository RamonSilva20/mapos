<?php

require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'checklist_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'general_helper.php';
require_once APPPATH . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . '20261209100000_create_checklists.php';
require_once APPPATH . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . '20261209110000_add_checklist_fotos.php';
require_once APPPATH . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . '20261212160000_add_observacao_cliente_checklist.php';

/**
 * As migrations usam DDL do MariaDB/MySQL (ENUM, information_schema, ALTER ...
 * MODIFY), que o SQLite em memória dos outros testes não entende. Este teste
 * roda contra um servidor de verdade e por isso só liga quando o ambiente o
 * fornece; sem isso ele aparece como PULADO (nunca como aprovado):
 *
 *   MAPOS_TEST_MYSQL_HOST=127.0.0.1 MAPOS_TEST_MYSQL_USER=root \
 *   MAPOS_TEST_MYSQL_PASS=segredo [MAPOS_TEST_MYSQL_PORT=3306] composer test
 *
 * O usuário precisa poder criar e apagar bancos. Cada teste cria um banco
 * descartável de nome aleatório e o apaga no fim; nada além disso é tocado.
 * Nunca aponte isto para um servidor de produção.
 */
final class ChecklistMigrationTest extends MaposTestCase
{
    private ?mysqli $admin = null;

    private string $banco = '';

    private object $bd;

    protected function setUp(): void
    {
        parent::setUp();

        $host = getenv('MAPOS_TEST_MYSQL_HOST');
        if ($host === false || $host === '' || ! extension_loaded('mysqli')) {
            $this->markTestSkipped('Defina MAPOS_TEST_MYSQL_HOST/USER/PASS (e a extensão mysqli) para testar as migrations num MariaDB/MySQL de teste.');
        }

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        try {
            $this->admin = new mysqli($host, (string) getenv('MAPOS_TEST_MYSQL_USER'), (string) getenv('MAPOS_TEST_MYSQL_PASS'), '', (int) (getenv('MAPOS_TEST_MYSQL_PORT') ?: 3306));
        } catch (mysqli_sql_exception $erro) {
            $this->markTestSkipped('Não foi possível conectar ao banco de teste: ' . $erro->getMessage());
        }

        $this->banco = 'mapos_test_checklist_' . bin2hex(random_bytes(4));
        $this->admin->query("CREATE DATABASE `{$this->banco}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        $this->admin->select_db($this->banco);

        $bd = &DB([
            'dsn' => '',
            'hostname' => $host,
            'username' => (string) getenv('MAPOS_TEST_MYSQL_USER'),
            'password' => (string) getenv('MAPOS_TEST_MYSQL_PASS'),
            'database' => $this->banco,
            'dbdriver' => 'mysqli',
            'dbprefix' => '',
            'pconnect' => false,
            'db_debug' => true,
            'cache_on' => false,
            'cachedir' => '',
            'char_set' => 'utf8mb4',
            'dbcollat' => 'utf8mb4_general_ci',
            'swap_pre' => '',
            'encrypt' => false,
            'compress' => false,
            'stricton' => false,
            'failover' => [],
            'port' => (int) (getenv('MAPOS_TEST_MYSQL_PORT') ?: 3306),
        ]);
        $this->bd = $bd;

        // Tabelas do MapOS que as chaves estrangeiras das migrations referenciam.
        $this->admin->query('CREATE TABLE `os` (`idOs` INT(11) NOT NULL AUTO_INCREMENT, PRIMARY KEY (`idOs`)) ENGINE=InnoDB');
        $this->admin->query('CREATE TABLE `usuarios` (`idUsuarios` INT(11) NOT NULL AUTO_INCREMENT, `nome` VARCHAR(80) NOT NULL, PRIMARY KEY (`idUsuarios`)) ENGINE=InnoDB');
        $this->admin->query('CREATE TABLE `permissoes` (`idPermissao` INT(11) NOT NULL, `permissoes` TEXT NULL, PRIMARY KEY (`idPermissao`)) ENGINE=InnoDB');
        $this->admin->query("INSERT INTO `permissoes` VALUES (1, '{\"vOs\":1}')");
        $this->admin->query('INSERT INTO `usuarios` (`idUsuarios`, `nome`) VALUES (1, \'Técnico Legado\')');
        $this->admin->query('INSERT INTO `os` (`idOs`) VALUES (1), (2)');
    }

    protected function tearDown(): void
    {
        if ($this->admin !== null && $this->banco !== '') {
            $this->admin->query("DROP DATABASE IF EXISTS `{$this->banco}`");
            $this->admin->close();
        }

        parent::tearDown();
    }

    // --- Apoio --------------------------------------------------------------

    /**
     * A migration real, com o banco de teste e um `load` que não faz nada (os
     * helpers já foram carregados com require_once no topo deste arquivo).
     */
    private function migration(string $classe): object
    {
        $carregador = new class {
            public function helper(...$ignorado): void
            {
            }
        };

        $migration = match ($classe) {
            'Migration_create_checklists' => new class extends Migration_create_checklists {
                public $load;
            },
            'Migration_add_checklist_fotos' => new class extends Migration_add_checklist_fotos {
                public $load;
            },
            'Migration_add_observacao_cliente_checklist' => new class extends Migration_add_observacao_cliente_checklist {
                public $load;
            },
        };
        $migration->db = $this->bd;
        $migration->load = $carregador;

        return $migration;
    }

    /** Roda um comando que se espera que o banco recuse; devolve true se foi aceito. */
    private function aceito(string $sql): bool
    {
        // O modo de erro do mysqli é global e o driver do CodeIgniter pode mudá-lo: fixa aqui.
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        try {
            $this->admin->query($sql);

            return true;
        } catch (mysqli_sql_exception) {
            return false;
        }
    }

    private function consulta(string $sql): array
    {
        $resultado = $this->admin->query($sql);

        return $resultado->fetch_all(MYSQLI_ASSOC);
    }

    private function valor(string $sql)
    {
        $linhas = $this->consulta($sql);

        return $linhas === [] ? null : array_values($linhas[0])[0];
    }

    private function executarScript(string $sql): void
    {
        $this->admin->multi_query($sql);
        do {
            $resultado = $this->admin->store_result();
            if ($resultado instanceof mysqli_result) {
                $resultado->free();
            }
        } while ($this->admin->more_results() && $this->admin->next_result());
    }

    private function carregarBancoAntigo(): void
    {
        $this->executarScript((string) file_get_contents(__DIR__ . '/../Support/checklist_legado.sql'));
    }

    private function tabelas(): array
    {
        return array_column($this->consulta("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$this->banco}'"), 't');
    }

    private function marca(string $tabela): string
    {
        return (string) $this->valor("SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$this->banco}' AND TABLE_NAME = '{$tabela}'");
    }

    private function regraDaChave(string $tabela, string $coluna, string $referencia): ?string
    {
        return $this->valor(
            "SELECT r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
             ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
             WHERE k.TABLE_SCHEMA = '{$this->banco}' AND k.TABLE_NAME = '{$tabela}' AND k.COLUMN_NAME = '{$coluna}' AND k.REFERENCED_TABLE_NAME = '{$referencia}'"
        );
    }

    private function totalDeChaves(string $tabela, string $coluna, string $referencia): int
    {
        return (int) $this->valor(
            "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = '{$this->banco}' AND TABLE_NAME = '{$tabela}' AND COLUMN_NAME = '{$coluna}' AND REFERENCED_TABLE_NAME = '{$referencia}'"
        );
    }

    private function permissoesDoAdministrador(): array
    {
        return json_decode((string) $this->valor('SELECT permissoes FROM permissoes WHERE idPermissao = 1'), true);
    }

    private function subirTudo(): void
    {
        $this->migration('Migration_create_checklists')->up();
        $this->migration('Migration_add_checklist_fotos')->up();
        $this->migration('Migration_add_observacao_cliente_checklist')->up();
    }

    private function desfazerTudo(): void
    {
        $this->migration('Migration_add_observacao_cliente_checklist')->down();
        $this->migration('Migration_add_checklist_fotos')->down();
        $this->migration('Migration_create_checklists')->down();
    }

    /** Dados falsos no formato do banco antigo (nada vem do banco real da Ytech). */
    private function inserirDadosAntigos(): void
    {
        $this->executarScript("
            INSERT INTO checklist_models (idChecklist, nomeModelo, ativo, tipoEquipamento, dataCadastro, dataModificacao) VALUES (1, 'Notebook antigo', 1, 'Notebook', '2025-01-01 08:00:00', '2025-01-02 08:00:00');
            INSERT INTO checklist_items (idItem, idChecklist, nomeItem, tipoResposta, opcoesResposta, obrigatorio, ordem) VALUES
              (1, 1, 'Liga?', 'boolean', NULL, 1, 1),
              (2, 1, 'Cor', 'selecao_unica', 'Preto\nBranco', 0, 2),
              (3, 1, 'Pergunta sem resposta', 'texto', NULL, 0, 3);
            INSERT INTO os_checklist (idOsChecklist, idOs, idChecklist, dataPreenchimento, preenchidoPor) VALUES
              (1, 1, 1, '2025-02-03 09:30:00', 1),
              (2, 2, 1, '2025-02-04 10:00:00', 1);
            INSERT INTO os_checklist_respostas (idResposta, idOsChecklist, idItem, resposta) VALUES
              (1, 1, 1, 'Sim'), (2, 1, 2, 'Preto'), (3, 2, 1, 'Nao');
        ");
    }

    // --- Banco vazio --------------------------------------------------------

    public function testBancoVazioCriaTudoMarcaAsTabelasEGaranteAsChaves(): void
    {
        $this->subirTudo();

        foreach (['checklist_categorias', 'checklist_models', 'checklist_items', 'os_checklist', 'os_checklist_respostas'] as $tabela) {
            $this->assertSame(Migration_create_checklists::MARCA, $this->marca($tabela), "{$tabela} criada pela migration leva a marca");
        }
        $this->assertSame(Migration_add_checklist_fotos::MARCA, $this->marca('os_checklist_anexos'));

        $this->assertSame('RESTRICT', $this->regraDaChave('os_checklist', 'idOs', 'os'), 'o histórico não some com a OS');
        $this->assertSame('RESTRICT', $this->regraDaChave('os_checklist', 'idChecklist', 'checklist_models'));
        $this->assertSame('SET NULL', $this->regraDaChave('os_checklist', 'preenchidoPor', 'usuarios'));
        $this->assertSame('CASCADE', $this->regraDaChave('os_checklist_respostas', 'idOsChecklist', 'os_checklist'));
        $this->assertNull($this->regraDaChave('os_checklist_respostas', 'idItem', 'checklist_items'), 'resposta não depende do item vivo');
        $this->assertSame('CASCADE', $this->regraDaChave('os_checklist_anexos', 'idOsChecklist', 'os_checklist'));

        $this->assertSame(1, (int) $this->valor("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = '{$this->banco}' AND TABLE_NAME = 'os_checklist_respostas' AND INDEX_NAME = 'uq_resposta_item' AND SEQ_IN_INDEX = 1"));
        // O MariaDB devolve o padrão entre aspas simples; o MySQL, sem.
        $this->assertSame('rascunho', trim((string) $this->valor("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$this->banco}' AND TABLE_NAME = 'os_checklist' AND COLUMN_NAME = 'status'"), "'"));
        $this->assertSame(6, (int) $this->valor('SELECT COUNT(*) FROM checklist_categorias'));

        $permissoes = $this->permissoesDoAdministrador();
        foreach (['vChecklist', 'aChecklist', 'eChecklist', 'dChecklist', 'cChecklist'] as $codigo) {
            $this->assertSame(1, $permissoes[$codigo]);
        }
        $this->assertSame(1, $permissoes['vOs'], 'as permissões que já existiam ficam');
    }

    public function testRodarDeNovoEIdempotente(): void
    {
        $this->subirTudo();
        $antes = $this->consulta('SELECT * FROM checklist_categorias ORDER BY idCategoria');

        $this->subirTudo();

        $this->assertSame($antes, $this->consulta('SELECT * FROM checklist_categorias ORDER BY idCategoria'));
        $this->assertSame(1, (int) $this->valor("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = '{$this->banco}' AND TABLE_NAME = 'os_checklist_respostas' AND INDEX_NAME = 'uq_resposta_item' AND SEQ_IN_INDEX = 1"));
        $this->assertSame(1, $this->totalDeChaves('os_checklist', 'idOs', 'os'), 'sem chaves duplicadas');
    }

    public function testMigrationCorretivaAdicionaObservacaoClienteQuandoJaEstavaRegistrada(): void
    {
        $this->subirTudo();
        $this->admin->query("INSERT INTO checklist_models (nomeModelo, dataCadastro, dataModificacao) VALUES ('Modelo', NOW(), NOW())");
        $this->admin->query("INSERT INTO checklist_items (idChecklist, nomeItem, tipoResposta) VALUES (1, 'Pergunta', 'conformidade')");
        $this->admin->query("INSERT INTO os_checklist (idOs, idChecklist, dataPreenchimento, preenchidoPor) VALUES (1, 1, NOW(), 1)");
        $this->admin->query('INSERT INTO os_checklist_respostas (idOsChecklist, idItem, resposta, observacao) VALUES (1, 1, "conforme", "mantém")');
        $this->admin->query('ALTER TABLE os_checklist_respostas DROP COLUMN observacaoCliente');

        $this->migration('Migration_add_observacao_cliente_checklist')->up();

        $this->assertSame('0', (string) $this->valor("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$this->banco}' AND TABLE_NAME = 'os_checklist_respostas' AND COLUMN_NAME = 'observacaoCliente'"));
        $this->assertSame('mantém', (string) $this->valor('SELECT observacao FROM os_checklist_respostas WHERE idOsChecklist = 1'));
    }

    public function testDownApagaSoOQueAMigrationCriouESeRecusaComDados(): void
    {
        $this->subirTudo();
        $this->desfazerTudo();

        $this->assertSame(['os', 'permissoes', 'usuarios'], array_values(array_intersect(['os', 'permissoes', 'usuarios'], $this->tabelas())));
        foreach (['checklist_categorias', 'checklist_models', 'checklist_items', 'os_checklist', 'os_checklist_respostas', 'os_checklist_anexos'] as $tabela) {
            $this->assertNotContains($tabela, $this->tabelas());
        }
        $this->assertArrayNotHasKey('vChecklist', $this->permissoesDoAdministrador());
        $this->assertSame(1, $this->permissoesDoAdministrador()['vOs']);
    }

    public function testDownSeRecusaAApagarTabelaCriadaQueTemRegistros(): void
    {
        $this->subirTudo();
        $this->admin->query("INSERT INTO checklist_models (nomeModelo, dataCadastro, dataModificacao) VALUES ('Em uso', NOW(), NOW())");

        $this->migration('Migration_add_checklist_fotos')->down();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Rollback recusado');

        try {
            $this->migration('Migration_create_checklists')->down();
        } finally {
            $this->assertContains('checklist_models', $this->tabelas(), 'nada foi apagado');
            $this->assertContains('os_checklist', $this->tabelas());
            $this->assertSame(1, $this->permissoesDoAdministrador()['vChecklist'], 'as permissões também ficaram');
        }
    }

    // --- Banco com as tabelas antigas ---------------------------------------

    public function testBancoAntigoNaoERecriadoNemMarcadoEOsDadosFicam(): void
    {
        $this->carregarBancoAntigo();
        $this->inserirDadosAntigos();
        $contagemAntes = [
            'checklist_models' => (int) $this->valor('SELECT COUNT(*) FROM checklist_models'),
            'checklist_items' => (int) $this->valor('SELECT COUNT(*) FROM checklist_items'),
            'os_checklist' => (int) $this->valor('SELECT COUNT(*) FROM os_checklist'),
            'os_checklist_respostas' => (int) $this->valor('SELECT COUNT(*) FROM os_checklist_respostas'),
        ];
        $respostasAntes = $this->consulta('SELECT idResposta, idOsChecklist, idItem, resposta FROM os_checklist_respostas ORDER BY idResposta');
        $datasAntes = $this->consulta('SELECT idOsChecklist, dataPreenchimento, preenchidoPor FROM os_checklist ORDER BY idOsChecklist');

        $this->subirTudo();

        foreach (array_keys($contagemAntes) as $tabela) {
            $this->assertSame($contagemAntes[$tabela], (int) $this->valor("SELECT COUNT(*) FROM `{$tabela}`"), "{$tabela}: nenhum registro perdido ou criado");
            $this->assertNotSame(Migration_create_checklists::MARCA, $this->marca($tabela), "{$tabela} já existia: não leva a marca de criada");
        }
        $this->assertSame(Migration_create_checklists::MARCA, $this->marca('checklist_categorias'), 'só a tabela nova leva a marca');

        $this->assertSame($respostasAntes, $this->consulta('SELECT idResposta, idOsChecklist, idItem, resposta FROM os_checklist_respostas ORDER BY idResposta'), 'respostas intactas');
        $this->assertSame($datasAntes, $this->consulta('SELECT idOsChecklist, dataPreenchimento, preenchidoPor FROM os_checklist ORDER BY idOsChecklist'), 'datas e técnicos intactos');
    }

    public function testRegistrosAntigosGanhamSnapshotReconstruidoSemInventarHistoria(): void
    {
        $this->carregarBancoAntigo();
        $this->inserirDadosAntigos();

        $this->subirTudo();

        $linhas = $this->consulta('SELECT * FROM os_checklist ORDER BY idOsChecklist');
        $this->assertCount(2, $linhas);

        foreach ($linhas as $linha) {
            $this->assertSame('nao_informada', $linha['etapa'], 'a etapa não é inventada');
            $this->assertSame('concluido', $linha['status']);
            $this->assertNull($linha['dataConclusao'], 'a data de conclusão não é inventada');
            $this->assertNull($linha['concluidoPorNome']);
            $this->assertSame('Técnico Legado', $linha['tecnicoNome']);
            $this->assertSame('Notebook antigo', $linha['modeloNome']);

            $snapshot = checklistSnapshotDecodificar($linha['snapshot']);
            $this->assertNotNull($snapshot);
            $this->assertTrue(checklistEhReconstruido($snapshot));
            $this->assertSame(0, $snapshot['modelo']['versao']);
            $this->assertNotContains(true, array_column($snapshot['itens'], 'visivelCliente'), 'nada vai para o cliente por conta própria');
        }

        $primeiro = checklistSnapshotDecodificar($linhas[0]['snapshot']);
        $this->assertSame(['Liga?', 'Cor'], array_column($primeiro['itens'], 'nome'), 'só as perguntas com resposta, na ordem do modelo');
        $segundo = checklistSnapshotDecodificar($linhas[1]['snapshot']);
        $this->assertSame(['Liga?'], array_column($segundo['itens'], 'nome'));
    }

    public function testBancoAntigoRecebeAsChavesNovasPelaEstruturaEMantemOsTiposAntigos(): void
    {
        $this->carregarBancoAntigo();
        $this->subirTudo();

        $this->assertSame('RESTRICT', $this->regraDaChave('os_checklist', 'idOs', 'os'));
        $this->assertSame('RESTRICT', $this->regraDaChave('os_checklist', 'idChecklist', 'checklist_models'));
        $this->assertSame('SET NULL', $this->regraDaChave('os_checklist', 'preenchidoPor', 'usuarios'));
        $this->assertNull($this->regraDaChave('os_checklist_respostas', 'idItem', 'checklist_items'), 'a chave antiga do item foi removida');
        $this->assertSame(1, $this->totalDeChaves('os_checklist', 'preenchidoPor', 'usuarios'), 'sem chave antiga sobrando');

        $tipo = (string) $this->valor("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$this->banco}' AND TABLE_NAME = 'checklist_items' AND COLUMN_NAME = 'tipoResposta'");
        foreach (['boolean', 'texto', 'numero', 'selecao_unica', 'selecao_multipla', 'conformidade'] as $valor) {
            $this->assertStringContainsString("'{$valor}'", $tipo, "enum com {$valor}");
        }
        $this->assertSame('YES', $this->valor("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$this->banco}' AND TABLE_NAME = 'os_checklist' AND COLUMN_NAME = 'preenchidoPor'"));
    }

    public function testBancoAntigoComChaveDeNomeDiferenteTambemEhCorrigido(): void
    {
        $this->carregarBancoAntigo();
        // Banco antigo com a chave do técnico renomeada: a detecção não pode depender do nome.
        $this->admin->query('ALTER TABLE os_checklist DROP FOREIGN KEY fk_os_checklist_user');
        $this->admin->query('ALTER TABLE os_checklist ADD CONSTRAINT chave_com_outro_nome FOREIGN KEY (preenchidoPor) REFERENCES usuarios (idUsuarios) ON DELETE CASCADE ON UPDATE CASCADE');

        $this->subirTudo();

        $this->assertSame('SET NULL', $this->regraDaChave('os_checklist', 'preenchidoPor', 'usuarios'));
        $this->assertSame(1, $this->totalDeChaves('os_checklist', 'preenchidoPor', 'usuarios'));
    }

    public function testComportamentoDasChavesNoBancoAntigoJaMigrado(): void
    {
        $this->carregarBancoAntigo();
        $this->inserirDadosAntigos();
        $this->subirTudo();

        // Excluir a OS que tem checklist é recusado pelo banco (a aplicação mostra a mensagem antes).
        $this->assertFalse($this->aceito('DELETE FROM os WHERE idOs = 1'), 'o banco deve recusar excluir a OS com checklist');
        $this->assertSame(1, (int) $this->valor('SELECT COUNT(*) FROM os WHERE idOs = 1'));

        // Excluir o técnico não apaga os checklists, e o nome dele continua gravado.
        $this->admin->query('DELETE FROM usuarios WHERE idUsuarios = 1');
        $this->assertSame(2, (int) $this->valor('SELECT COUNT(*) FROM os_checklist'));
        $this->assertSame(2, (int) $this->valor('SELECT COUNT(*) FROM os_checklist WHERE preenchidoPor IS NULL AND tecnicoNome = \'Técnico Legado\''));

        // Excluir uma pergunta do modelo não apaga as respostas do histórico.
        $this->admin->query('DELETE FROM checklist_items WHERE idItem = 2');
        $this->assertSame(3, (int) $this->valor('SELECT COUNT(*) FROM os_checklist_respostas'));

        // Excluir um modelo usado é recusado.
        $this->assertFalse($this->aceito('DELETE FROM checklist_models WHERE idChecklist = 1'), 'o banco deve recusar excluir o modelo usado');
        $this->assertSame(1, (int) $this->valor('SELECT COUNT(*) FROM checklist_models'));
    }

    public function testDownNaoMexeNasTabelasDoBancoAntigoNemNosDados(): void
    {
        $this->carregarBancoAntigo();
        $this->inserirDadosAntigos();
        $this->subirTudo();

        $this->desfazerTudo();

        foreach (['checklist_models', 'checklist_items', 'os_checklist', 'os_checklist_respostas'] as $tabela) {
            $this->assertContains($tabela, $this->tabelas(), "{$tabela} do banco antigo nunca é apagada pelo down()");
        }
        $this->assertSame(2, (int) $this->valor('SELECT COUNT(*) FROM os_checklist'));
        $this->assertSame(3, (int) $this->valor('SELECT COUNT(*) FROM os_checklist_respostas'));
        $this->assertSame(3, (int) $this->valor('SELECT COUNT(*) FROM checklist_items'));
        // O que a migration criou sai: a tabela de categorias e a das fotos.
        $this->assertNotContains('checklist_categorias', $this->tabelas());
        $this->assertNotContains('os_checklist_anexos', $this->tabelas());
    }

    // --- Falha, execução parcial e repetição --------------------------------

    public function testRespostasDuplicadasInterrompemSemAlterarDadosNemConcederPermissoes(): void
    {
        $this->carregarBancoAntigo();
        $this->inserirDadosAntigos();
        $this->admin->query('INSERT INTO os_checklist_respostas (idOsChecklist, idItem, resposta) VALUES (1, 1, \'duplicada\')');

        try {
            $this->migration('Migration_create_checklists')->up();
            $this->fail('a migration deveria parar diante de respostas duplicadas');
        } catch (RuntimeException $erro) {
            $this->assertStringContainsString('duplicadas', $erro->getMessage());
        }

        $this->assertSame(4, (int) $this->valor('SELECT COUNT(*) FROM os_checklist_respostas'), 'nenhuma resposta foi tocada');
        $this->assertArrayNotHasKey('vChecklist', $this->permissoesDoAdministrador(), 'sem sucesso, sem permissões');

        // Depois de resolver a duplicidade, a mesma migration conclui.
        $this->admin->query("DELETE FROM os_checklist_respostas WHERE resposta = 'duplicada'");
        $this->subirTudo();

        $this->assertSame(1, $this->permissoesDoAdministrador()['cChecklist']);
        $this->assertSame(3, (int) $this->valor('SELECT COUNT(*) FROM os_checklist_respostas'));
    }

    public function testExecucaoParcialNaoEConsideradaSucessoEPodeSerRepetida(): void
    {
        // Falta uma tabela que uma chave estrangeira precisa: a criação de os_checklist falha no meio.
        $this->admin->query('DROP TABLE usuarios');

        try {
            $this->migration('Migration_create_checklists')->up();
            $this->fail('a migration deveria falhar sem a tabela usuarios');
        } catch (RuntimeException $erro) {
            $this->assertStringContainsString('Comando falhou', $erro->getMessage());
        }

        $this->assertArrayNotHasKey('vChecklist', $this->permissoesDoAdministrador(), 'falha parcial não concede permissões');
        $this->assertContains('checklist_models', $this->tabelas(), 'o que já tinha sido criado continua');
        $this->assertNotContains('os_checklist', $this->tabelas());

        // Corrigido o problema, repetir a migration termina o trabalho.
        $this->admin->query('CREATE TABLE `usuarios` (`idUsuarios` INT(11) NOT NULL AUTO_INCREMENT, `nome` VARCHAR(80) NOT NULL, PRIMARY KEY (`idUsuarios`)) ENGINE=InnoDB');
        $this->subirTudo();

        $this->assertContains('os_checklist_respostas', $this->tabelas());
        $this->assertSame(1, $this->permissoesDoAdministrador()['vChecklist']);
        $this->assertSame(Migration_create_checklists::MARCA, $this->marca('checklist_models'), 'as criadas na primeira tentativa continuam marcadas como criadas por ela');
    }

    public function testFalhaDeComandoViraExcecaoMesmoComDbDebugDesligado(): void
    {
        $this->bd->db_debug = false;
        $this->admin->query('DROP TABLE usuarios');

        $this->expectException(RuntimeException::class);
        $this->migration('Migration_create_checklists')->up();
    }
}
