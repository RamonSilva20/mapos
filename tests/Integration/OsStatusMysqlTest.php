<?php

require_once APPPATH . 'database/migrations/20261201000000_create_os_status.php';
require_once BASEPATH . 'database/DB_forge.php';
require_once BASEPATH . 'database/drivers/mysqli/mysqli_forge.php';

/**
 * Executar com MAPOS_TEST_MYSQL_HOST, MAPOS_TEST_MYSQL_USER e MAPOS_TEST_MYSQL_PASSWORD.
 * O usuário de teste precisa poder criar e remover um banco temporário.
 */
final class OsStatusMysqlTest extends PHPUnit\Framework\TestCase
{
    public function testMigraStatusComCollationsDiferentesNoHistorico(): void
    {
        $host = getenv('MAPOS_TEST_MYSQL_HOST');
        if (! $host) {
            self::markTestSkipped('Informe MAPOS_TEST_MYSQL_HOST para o teste de integração.');
        }

        $db = DB([
            'dbdriver' => 'mysqli',
            'hostname' => $host,
            'username' => getenv('MAPOS_TEST_MYSQL_USER'),
            'password' => getenv('MAPOS_TEST_MYSQL_PASSWORD'),
            'database' => '',
            'char_set' => 'utf8mb4',
            'dbcollat' => 'utf8mb4_unicode_ci',
            'db_debug' => false,
        ], true);
        $banco = 'mapos_test_' . bin2hex(random_bytes(8));
        self::assertTrue($db->query("CREATE DATABASE {$banco} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"));

        try {
            self::assertTrue($db->db_select($banco));
            $db->query('CREATE TABLE configuracoes (config VARCHAR(20) PRIMARY KEY, valor TEXT)');
            $db->query('CREATE TABLE os (idOs INT PRIMARY KEY, status VARCHAR(45))');
            $db->query('CREATE TABLE os_historico (os_id INT, status_anterior VARCHAR(45), status_novo VARCHAR(45) NOT NULL) COLLATE utf8mb4_general_ci');
            $db->query("INSERT INTO os VALUES (1, 'Aberto')");
            $db->query("INSERT INTO os_historico VALUES (1, NULL, 'Em revisão'), (1, 'Em revisão', 'Aberto')");

            $migration = new class() extends Migration_create_os_status {
                public $dbforge;
            };
            $migration->db = $db;
            $migration->dbforge = new CI_DB_mysqli_forge($db);
            $migration->up();

            $os = $db->query('SELECT s.nome FROM os o JOIN os_status s ON s.id = o.status_id')->row();
            self::assertSame('Aberto', $os->nome);
            $historico = $db->query('SELECT a.nome AS anterior, n.nome AS novo FROM os_historico h
                LEFT JOIN os_status a ON a.id = h.status_anterior_id
                JOIN os_status n ON n.id = h.status_novo_id ORDER BY h.status_anterior_id')->result_array();
            self::assertSame([
                ['anterior' => null, 'novo' => 'Em revisão'],
                ['anterior' => 'Em revisão', 'novo' => 'Aberto'],
            ], $historico);

            $migration->down();
            self::assertSame('Aberto', $db->query('SELECT status FROM os')->row()->status);
            self::assertSame('Em revisão', $db->query('SELECT status_anterior FROM os_historico WHERE status_novo = ?', ['Aberto'])->row()->status_anterior);

            $migration->up();
            self::assertSame(2, (int) $db->query('SELECT COUNT(*) AS n FROM os_historico WHERE status_novo_id IS NOT NULL')->row()->n);
        } catch (Error $erro) {
            $mensagem = $db->error()['message'];
            throw $mensagem !== '' ? new RuntimeException($mensagem, 0, $erro) : $erro;
        } finally {
            $db->query("DROP DATABASE {$banco}");
            $db->close();
        }
    }
}
