<?php

/**
 * Tabela os_status no SQLite dos testes, com os 9 status da v5 nos mesmos ids
 * de OS_STATUS_PADRAO (os da migration create_os_status), para as consultas
 * que fazem o JOIN (osStatusJuntar).
 */
final class OsStatusTabela
{
    public static function criar(object $db): void
    {
        $db->query('CREATE TABLE os_status (id INTEGER PRIMARY KEY AUTOINCREMENT, nome VARCHAR(45) NOT NULL UNIQUE, etapa VARCHAR(20) NOT NULL,
            cor VARCHAR(20) NOT NULL, ordem INTEGER NOT NULL DEFAULT 0, listar INTEGER NOT NULL DEFAULT 1, ativo INTEGER NOT NULL DEFAULT 1)');
        foreach (OS_STATUS_PADRAO as $i => $status) {
            $db->insert('os_status', $status + ['ordem' => $i + 1, 'listar' => 1, 'ativo' => 1]);
        }
    }

    /**
     * Fixtures que inserem as OS pelo nome do status (como na v5): troca a
     * coluna status por status_id, como a migration faz. Cria os_status se
     * ainda não existir.
     */
    public static function converter(object $db, string $tabela = 'os'): void
    {
        if ((int) $db->query("SELECT COUNT(*) AS n FROM sqlite_master WHERE type = 'table' AND name = 'os_status'")->row('n') === 0) {
            self::criar($db);
        }
        $db->query("ALTER TABLE {$tabela} ADD COLUMN status_id INTEGER NULL");
        $db->query("UPDATE {$tabela} SET status_id = (SELECT s.id FROM os_status s WHERE s.nome = {$tabela}.status)");
        $db->query("ALTER TABLE {$tabela} DROP COLUMN status");
    }

    /** Id de um status da v5 pelo nome. */
    public static function id(string $nome): int
    {
        foreach (OS_STATUS_PADRAO as $status) {
            if ($status['nome'] === $nome) {
                return $status['id'];
            }
        }

        throw new InvalidArgumentException("Status da v5 desconhecido: {$nome}");
    }
}
