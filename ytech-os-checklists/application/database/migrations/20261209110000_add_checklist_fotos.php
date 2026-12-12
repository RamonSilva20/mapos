<?php

/**
 * Fotografias dos checklists técnicos (Ytech-OS).
 *
 * - checklist_items.permiteFoto: o administrador marca as perguntas que aceitam
 *   fotos. Vai para o snapshot do checklist, como as demais propriedades.
 * - os_checklist_anexos: uma linha por foto, ligada ao checklist e, quando for
 *   o caso, à pergunta (idItem do snapshot; NULL = foto geral do checklist).
 *   As colunas path, anexo e thumb seguem a tabela anexos das OS, então a
 *   leitura usa armazenamentoArquivoDoAnexo(): o arquivo fica em STORAGE_PATH
 *   (fora de assets/) e só sai por Checklists::foto, com permissão.
 *
 * Excluir o usuário que enviou não apaga a foto (SET NULL, com o nome guardado).
 *
 * Mesmas garantias da migration create_checklists: cada comando é conferido,
 * a tabela criada leva a marca no COMMENT, a conferência final decide o
 * sucesso, e o down() só desfaz o que esta migration criou.
 */
class Migration_add_checklist_fotos extends CI_Migration
{
    public const MARCA = 'ytech-os: criada pela migration add_checklist_fotos';

    public function up()
    {
        if (! $this->colunaExiste('checklist_items', 'permiteFoto')) {
            $this->sql('ALTER TABLE `checklist_items` ADD COLUMN `permiteFoto` TINYINT(1) NOT NULL DEFAULT 0');
        }

        if (! $this->tabelaExiste('os_checklist_anexos')) {
            $this->sql("CREATE TABLE `os_checklist_anexos` (
                `idAnexo` INT(11) NOT NULL AUTO_INCREMENT,
                `idOsChecklist` INT(11) NOT NULL,
                `idItem` INT(11) NULL DEFAULT NULL,
                `anexo` VARCHAR(255) NOT NULL,
                `thumb` VARCHAR(255) NULL DEFAULT NULL,
                `path` VARCHAR(255) NOT NULL,
                `enviadoPor` INT(11) NULL DEFAULT NULL,
                `enviadoPorNome` VARCHAR(100) NULL DEFAULT NULL,
                `dataEnvio` DATETIME NOT NULL,
                PRIMARY KEY (`idAnexo`),
                KEY `idx_os_checklist_anexos_item` (`idOsChecklist`, `idItem`),
                KEY `fk_os_checklist_anexos_user` (`enviadoPor`),
                CONSTRAINT `fk_os_checklist_anexos_checklist` FOREIGN KEY (`idOsChecklist`) REFERENCES `os_checklist` (`idOsChecklist`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_os_checklist_anexos_user` FOREIGN KEY (`enviadoPor`) REFERENCES `usuarios` (`idUsuarios`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='" . self::MARCA . "'");
        }

        $this->conferirEstrutura();
    }

    /**
     * Só apaga a tabela se foi esta migration que a criou (marca no COMMENT) e
     * se estiver vazia. A coluna permiteFoto é desta migration e sai.
     */
    public function down()
    {
        if ($this->tabelaMarcada('os_checklist_anexos')) {
            $total = (int) $this->sql('SELECT COUNT(*) AS total FROM `os_checklist_anexos`')->row()->total;
            if ($total > 0) {
                throw new RuntimeException("Rollback recusado: há {$total} foto(s) em os_checklist_anexos. Os arquivos em STORAGE_PATH/checklists ficariam órfãos; faça backup e remova as fotos conscientemente antes.");
            }
            $this->sql('DROP TABLE `os_checklist_anexos`');
        }

        if ($this->colunaExiste('checklist_items', 'permiteFoto')) {
            $this->sql('ALTER TABLE `checklist_items` DROP COLUMN `permiteFoto`');
        }
    }

    private function conferirEstrutura(): void
    {
        $problemas = [];

        if (! $this->colunaExiste('checklist_items', 'permiteFoto')) {
            $problemas[] = 'coluna checklist_items.permiteFoto ausente';
        }

        if (! $this->tabelaExiste('os_checklist_anexos')) {
            $problemas[] = 'tabela os_checklist_anexos ausente';
        } else {
            foreach (['idAnexo', 'idOsChecklist', 'idItem', 'anexo', 'thumb', 'path', 'enviadoPor', 'enviadoPorNome', 'dataEnvio'] as $coluna) {
                if (! $this->colunaExiste('os_checklist_anexos', $coluna)) {
                    $problemas[] = "coluna os_checklist_anexos.{$coluna} ausente";
                }
            }

            $regras = $this->sql(
                'SELECT k.COLUMN_NAME AS coluna, r.DELETE_RULE AS regra
                 FROM information_schema.KEY_COLUMN_USAGE k
                 JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                   ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
                 WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL',
                ['os_checklist_anexos']
            )->result_array();
            $porColuna = array_column($regras, 'regra', 'coluna');
            if (($porColuna['idOsChecklist'] ?? null) !== 'CASCADE') {
                $problemas[] = 'chave os_checklist_anexos.idOsChecklist deveria ser CASCADE';
            }
            if (($porColuna['enviadoPor'] ?? null) !== 'SET NULL') {
                $problemas[] = 'chave os_checklist_anexos.enviadoPor deveria ser SET NULL';
            }
        }

        if ($problemas !== []) {
            throw new RuntimeException('Migration add_checklist_fotos incompleta: ' . implode('; ', $problemas) . '. Corrija e execute de novo (a migration é repetível).');
        }
    }

    /**
     * @param  array<int, mixed>  $parametros
     * @return CI_DB_result|bool
     */
    private function sql(string $comando, array $parametros = [])
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;

        try {
            $resultado = $this->db->query($comando, $parametros);
        } catch (Throwable $erro) {
            // O mysqli do PHP 8.1+ lança exceção por padrão; sem isso, o CodeIgniter devolve false.
            throw new RuntimeException('Comando falhou: ' . strtok(trim($comando), "\n") . ' (' . $erro->getMessage() . ')', 0, $erro);
        } finally {
            $this->db->db_debug = $debug;
        }

        if ($resultado === false) {
            $erro = $this->db->error();

            throw new RuntimeException('Comando falhou: ' . strtok(trim($comando), "\n") . ' (' . ($erro['message'] ?? 'erro desconhecido') . ')');
        }

        return $resultado;
    }

    private function tabelaExiste(string $tabela): bool
    {
        return $this->sql('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$tabela])->num_rows() > 0;
    }

    private function tabelaMarcada(string $tabela): bool
    {
        $linha = $this->sql('SELECT TABLE_COMMENT AS marca FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$tabela])->row();

        return $linha !== null && $linha->marca === self::MARCA;
    }

    private function colunaExiste(string $tabela, string $coluna): bool
    {
        return $this->sql('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$tabela, $coluna])->num_rows() > 0;
    }
}
