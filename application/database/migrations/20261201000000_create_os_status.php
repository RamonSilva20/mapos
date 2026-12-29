<?php

/**
 * Status da OS configuráveis (v6).
 *
 * - Cria os_status e semeia os 9 status da v5 (nome, etapa, cor e ordem).
 *   "listar" vem da configuração os_status_list da v5.
 * - Nomes gravados em os.status ou no histórico que não são da lista (API v1,
 *   integrações, vazio) entram como status inativos, etapa aberta, no fim:
 *   nenhuma OS fica sem status nem some dos relatórios.
 * - os.status (texto) vira os.status_id (FK para os_status) e o histórico
 *   passa a guardar ids e a origem de cada mudança; os órfãos do histórico
 *   (OS já apagadas) saem antes da FK.
 * - Configurações os_status_inicial e os_status_faturar (ids).
 *
 * A parte de dados é SQL portátil (testada no SQLite); a de estrutura (FK,
 * NOT NULL, collation igual à da tabela os) só roda no MySQL. Pode rodar de
 * novo depois de uma falha no meio: confere coluna, índice e FK antes de criar.
 */
class Migration_create_os_status extends CI_Migration
{
    /** Status da v5, na ordem do fluxo: nome, etapa, cor (pill-status). */
    private const STATUS_V5 = [
        ['Orçamento', 'orcamento', 'neutral'],
        ['Negociação', 'orcamento', 'warning'],
        ['Aberto', 'aberta', 'success'],
        ['Aprovado', 'aberta', 'info'],
        ['Em Andamento', 'em_andamento', 'progress'],
        ['Aguardando Peças', 'aguardando', 'warning'],
        ['Finalizado', 'finalizada', 'azulescuro'],
        ['Faturado', 'faturada', 'roxo'],
        ['Cancelado', 'cancelada', 'danger'],
    ];

    private const SEM_STATUS = 'Sem status';

    private string $formatoNome = '%s';

    public function up()
    {
        $this->criarTabela();
        $this->semear();
        $this->apagarHistoricoOrfao();
        $this->importarDesconhecidos();
        $this->migrarOs();
        $this->migrarHistorico();
        $this->criarConfiguracoes();
    }

    public function down()
    {
        if ($this->db->table_exists('os_historico') && $this->db->field_exists('status_novo_id', 'os_historico')) {
            $this->removerFk('os_historico', 'os_historico_os');
            $this->removerFk('os_historico', 'os_historico_status_anterior');
            $this->removerFk('os_historico', 'os_historico_status_novo');
            foreach (['status_anterior' => true, 'status_novo' => false] as $coluna => $nulo) {
                if (! $this->db->field_exists($coluna, 'os_historico')) {
                    $this->dbforge->add_column('os_historico', [$coluna => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true]]);
                }
                $this->db->query("UPDATE os_historico SET {$coluna} = (SELECT s.nome FROM os_status s WHERE s.id = os_historico.{$coluna}_id)");
            }
            foreach (['status_anterior_id', 'status_novo_id', 'origem'] as $coluna) {
                $this->dbforge->drop_column('os_historico', $coluna);
            }
        }

        if ($this->db->field_exists('status_id', 'os')) {
            $this->removerFk('os', 'os_status_id');
            if (! $this->db->field_exists('status', 'os')) {
                $this->dbforge->add_column('os', ['status' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true]]);
            }
            $this->db->query('UPDATE os SET status = (SELECT s.nome FROM os_status s WHERE s.id = os.status_id)');
            $this->dbforge->drop_column('os', 'status_id');
        }

        foreach (['os_status_inicial', 'os_status_faturar'] as $config) {
            $this->db->where('config', $config)->delete('configuracoes');
        }
        $this->db->query('DROP TABLE IF EXISTS os_status');
    }

    private function mysql(): bool
    {
        return $this->db->dbdriver === 'mysqli';
    }

    private function criarTabela(): void
    {
        // CREATE TABLE IF NOT EXISTS: o table_exists() do CodeIgniter guarda a
        // lista de tabelas em cache e não enxerga uma criada nesta execução.
        if (! $this->mysql()) {
            $this->db->query('CREATE TABLE IF NOT EXISTS os_status (id INTEGER PRIMARY KEY AUTOINCREMENT, nome VARCHAR(45) NOT NULL UNIQUE, etapa VARCHAR(20) NOT NULL,
                cor VARCHAR(20) NOT NULL, ordem INTEGER NOT NULL DEFAULT 0, listar INTEGER NOT NULL DEFAULT 1, ativo INTEGER NOT NULL DEFAULT 1)');

            return;
        }

        // Mesmo charset e collation da tabela os: o JOIN por nome (os.status =
        // os_status.nome) não pode misturar collations (erro 1267 em bancos
        // vindos da 4.x).
        $tabela = $this->db->query(
            'SELECT t.TABLE_COLLATION AS colacao, c.CHARACTER_SET_NAME AS charset FROM information_schema.TABLES t
             JOIN information_schema.COLLATION_CHARACTER_SET_APPLICABILITY c ON c.COLLATION_NAME = t.TABLE_COLLATION
             WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = ?',
            ['os']
        )->row();
        $charset = $tabela !== null ? 'DEFAULT CHARSET=' . $tabela->charset . ' COLLATE=' . $tabela->colacao : '';

        $this->db->query("CREATE TABLE IF NOT EXISTS os_status (
            id INT(11) NOT NULL AUTO_INCREMENT,
            nome VARCHAR(45) NOT NULL,
            etapa VARCHAR(20) NOT NULL,
            cor VARCHAR(20) NOT NULL,
            ordem INT(11) NOT NULL DEFAULT 0,
            listar TINYINT(1) NOT NULL DEFAULT 1,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (id),
            UNIQUE KEY os_status_nome (nome),
            KEY os_status_etapa (etapa)
        ) ENGINE=InnoDB {$charset}");

        // Em uma retomada, os_status pode já existir com outra collation.
        $nome = $this->db->query(
            'SELECT CHARACTER_SET_NAME AS charset, COLLATION_NAME AS colacao FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['os_status', 'nome']
        )->row();
        if ($nome === null) {
            throw new RuntimeException('Não foi possível criar a tabela os_status; veja o log da aplicação.');
        }
        $this->formatoNome = "CONVERT(%s USING {$nome->charset}) COLLATE {$nome->colacao}";
    }

    /** O histórico e até os.status podem ter collation diferente da tabela os. */
    private function nomeLegado(string $coluna): string
    {
        return sprintf($this->formatoNome, $coluna);
    }

    private function semear(): void
    {
        if ($this->db->count_all('os_status') > 0) {
            return;
        }

        $listar = $this->statusListados();
        foreach (self::STATUS_V5 as $i => [$nome, $etapa, $cor]) {
            $this->db->insert('os_status', [
                'nome' => $nome,
                'etapa' => $etapa,
                'cor' => $cor,
                'ordem' => $i + 1,
                'listar' => $listar === null || in_array($nome, $listar, true) ? 1 : 0,
                'ativo' => 1,
            ]);
        }
    }

    /**
     * Histórico de OS que não existem mais (a API v1 e a guarda de
     * historicoDisponivel não apagavam): a FK com CASCADE não nasceria, e os
     * nomes de status deles não devem virar status novos.
     */
    private function apagarHistoricoOrfao(): void
    {
        if (! $this->db->table_exists('os_historico')) {
            return;
        }

        $this->db->query('DELETE FROM os_historico WHERE NOT EXISTS (SELECT 1 FROM os WHERE os.idOs = os_historico.os_id)');
        $orfaos = $this->db->affected_rows();
        if ($orfaos > 0 && function_exists('log_message')) {
            log_message('info', "create_os_status: {$orfaos} registro(s) de histórico de OS apagadas foram removidos.");
        }
    }

    /** Status marcados em os_status_list (null = todos, como na v5). */
    private function statusListados(): ?array
    {
        if (! $this->db->table_exists('configuracoes')) {
            return null;
        }
        $linha = $this->db->where('config', 'os_status_list')->get('configuracoes')->row();
        $lista = $linha !== null ? json_decode((string) $linha->valor, true) : null;
        $lista = is_array($lista) ? array_values(array_filter($lista, 'is_string')) : [];

        return $lista === [] ? null : $lista;
    }

    /**
     * Nomes fora da lista viram status inativos. A comparação é a do próprio
     * banco (a mesma do JOIN de migrarOs), então "aberto" e "Aberto " casam
     * com "Aberto" numa collation _ci e não estouram o UNIQUE.
     */
    private function importarDesconhecidos(): void
    {
        $fontes = [];
        if ($this->db->field_exists('status', 'os')) {
            $fontes[] = ['os', 'status'];
        }
        if ($this->db->table_exists('os_historico')) {
            foreach (['status_anterior', 'status_novo'] as $coluna) {
                if ($this->db->field_exists($coluna, 'os_historico')) {
                    $fontes[] = ['os_historico', $coluna];
                }
            }
        }

        $ordem = (int) $this->db->select_max('ordem')->get('os_status')->row('ordem');
        // Com os_status_list restrito, a v5 escondia esses nomes da listagem padrão.
        $listar = $this->statusListados() === null ? 1 : 0;
        foreach ($fontes as [$tabela, $coluna]) {
            // status_anterior nulo é o registro de criação da OS, não um status.
            $semNulos = $coluna === 'status_anterior' ? " AND t.{$coluna} IS NOT NULL AND TRIM(t.{$coluna}) <> ''" : '';
            $legado = $this->nomeLegado("t.{$coluna}");
            $nomes = $this->db->query(
                "SELECT DISTINCT {$legado} AS nome FROM {$tabela} t
                 WHERE NOT EXISTS (SELECT 1 FROM os_status s WHERE s.nome = {$legado}){$semNulos}"
            )->result();

            foreach ($nomes as $linha) {
                $nome = trim((string) $linha->nome);
                $nome = $nome === '' ? self::SEM_STATUS : mb_substr($nome, 0, 45);
                if ($this->db->where('nome', $nome)->count_all_results('os_status') > 0) {
                    continue;
                }
                $this->db->insert('os_status', ['nome' => $nome, 'etapa' => 'aberta', 'cor' => 'neutral', 'ordem' => ++$ordem, 'listar' => $listar, 'ativo' => 0]);
            }
        }
    }

    /** Id para um nome vazio ou nulo. */
    private function idSemStatus(): ?int
    {
        $linha = $this->db->where('nome', self::SEM_STATUS)->get('os_status')->row();

        return $linha !== null ? (int) $linha->id : null;
    }

    private function migrarOs(): void
    {
        if (! $this->db->field_exists('status_id', 'os')) {
            $this->dbforge->add_column('os', ['status_id' => ['type' => 'INT', 'constraint' => 11, 'null' => true]]);
        }

        if ($this->db->field_exists('status', 'os')) {
            $legado = $this->nomeLegado('os.status');
            $this->db->query("UPDATE os SET status_id = (SELECT s.id FROM os_status s WHERE s.nome = {$legado}) WHERE status_id IS NULL");
            $semStatus = $this->idSemStatus();
            if ($semStatus !== null) {
                $this->db->query("UPDATE os SET status_id = ? WHERE status_id IS NULL AND (status IS NULL OR TRIM(status) = '')", [$semStatus]);
            }
        }

        $faltando = $this->db->where('status_id', null)->count_all_results('os');
        if ($faltando > 0) {
            throw new RuntimeException("create_os_status: {$faltando} OS ficaram sem status_id; nada foi apagado. Veja o log da aplicação.");
        }

        if ($this->mysql()) {
            $this->db->query('ALTER TABLE os MODIFY status_id INT(11) NOT NULL');
            $this->criarIndice('os', 'os_status_id_idx', 'status_id');
            $this->criarFk('os', 'os_status_id', 'status_id', 'os_status', 'id', 'RESTRICT');
        }

        if ($this->db->field_exists('status', 'os')) {
            $this->dbforge->drop_column('os', 'status');
        }
    }

    private function migrarHistorico(): void
    {
        if (! $this->db->table_exists('os_historico')) {
            return;
        }

        foreach (['status_anterior_id' => true, 'status_novo_id' => true] as $coluna => $nulo) {
            if (! $this->db->field_exists($coluna, 'os_historico')) {
                $this->dbforge->add_column('os_historico', [$coluna => ['type' => 'INT', 'constraint' => 11, 'null' => $nulo]]);
            }
        }
        if (! $this->db->field_exists('origem', 'os_historico')) {
            $this->dbforge->add_column('os_historico', ['origem' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true]]);
        }

        $semStatus = $this->idSemStatus();
        foreach (['status_anterior', 'status_novo'] as $coluna) {
            if (! $this->db->field_exists($coluna, 'os_historico')) {
                continue;
            }
            $legado = $this->nomeLegado("os_historico.{$coluna}");
            $this->db->query("UPDATE os_historico SET {$coluna}_id = (SELECT s.id FROM os_status s WHERE s.nome = {$legado}) WHERE {$coluna}_id IS NULL AND {$coluna} IS NOT NULL AND TRIM({$coluna}) <> ''");
        }
        if ($this->db->field_exists('status_novo', 'os_historico') && $semStatus !== null) {
            $this->db->query("UPDATE os_historico SET status_novo_id = ? WHERE status_novo_id IS NULL AND (status_novo IS NULL OR TRIM(status_novo) = '')", [$semStatus]);
        }
        $this->db->query("UPDATE os_historico SET origem = 'painel' WHERE origem IS NULL");

        $faltando = $this->db->where('status_novo_id', null)->count_all_results('os_historico');
        if ($faltando > 0) {
            throw new RuntimeException("create_os_status: {$faltando} registro(s) do histórico ficaram sem status; nada foi apagado. Veja o log da aplicação.");
        }

        if ($this->mysql()) {
            $this->db->query('ALTER TABLE os_historico MODIFY status_novo_id INT(11) NOT NULL');
            $this->db->query("ALTER TABLE os_historico MODIFY origem VARCHAR(20) NOT NULL DEFAULT 'painel'");
            $this->criarIndice('os_historico', 'os_historico_status_anterior_idx', 'status_anterior_id');
            $this->criarIndice('os_historico', 'os_historico_status_novo_idx', 'status_novo_id');
            $this->criarFk('os_historico', 'os_historico_os', 'os_id', 'os', 'idOs', 'CASCADE');
            $this->criarFk('os_historico', 'os_historico_status_anterior', 'status_anterior_id', 'os_status', 'id', 'RESTRICT');
            $this->criarFk('os_historico', 'os_historico_status_novo', 'status_novo_id', 'os_status', 'id', 'RESTRICT');
        }

        foreach (['status_anterior', 'status_novo'] as $coluna) {
            if ($this->db->field_exists($coluna, 'os_historico')) {
                $this->dbforge->drop_column('os_historico', $coluna);
            }
        }
    }

    private function criarConfiguracoes(): void
    {
        if (! $this->db->table_exists('configuracoes')) {
            return;
        }

        $id = static fn (object $db, string $nome): ?int => ($linha = $db->where('nome', $nome)->get('os_status')->row()) !== null ? (int) $linha->id : null;
        foreach (['os_status_inicial' => $id($this->db, 'Aberto'), 'os_status_faturar' => $id($this->db, 'Faturado')] as $config => $valor) {
            if ($valor !== null && $this->db->where('config', $config)->count_all_results('configuracoes') === 0) {
                $this->db->insert('configuracoes', ['config' => $config, 'valor' => (string) $valor]);
            }
        }
    }

    // --- Estrutura (MySQL) ---------------------------------------------------

    private function existeNoEsquema(string $tabela, string $nome, string $tipo): bool
    {
        $sql = $tipo === 'fk'
            ? 'SELECT COUNT(*) AS n FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = \'FOREIGN KEY\''
            : 'SELECT COUNT(*) AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?';

        return (int) $this->db->query($sql, [$tabela, $nome])->row('n') > 0;
    }

    private function criarIndice(string $tabela, string $nome, string $coluna): void
    {
        if (! $this->existeNoEsquema($tabela, $nome, 'indice')) {
            $this->db->query("CREATE INDEX {$nome} ON {$tabela} ({$coluna})");
        }
    }

    private function motor(string $tabela): string
    {
        return strtolower((string) $this->db->query('SELECT ENGINE AS motor FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$tabela])->row('motor'));
    }

    private function criarFk(string $tabela, string $nome, string $coluna, string $referencia, string $colunaReferencia, string $aoApagar): void
    {
        if ($this->existeNoEsquema($tabela, $nome, 'fk')) {
            return;
        }
        // Instalações antigas da 4.x podem ter tabelas MyISAM, que não aceitam
        // FK: o sistema confere as relações sozinho; só registra no log.
        if ($this->motor($tabela) !== 'innodb' || $this->motor($referencia) !== 'innodb') {
            if (function_exists('log_message')) {
                log_message('error', "create_os_status: a chave {$nome} não foi criada porque {$tabela} ou {$referencia} não é InnoDB.");
            }

            return;
        }
        $this->db->query("ALTER TABLE {$tabela} ADD CONSTRAINT {$nome} FOREIGN KEY ({$coluna}) REFERENCES {$referencia} ({$colunaReferencia}) ON DELETE {$aoApagar} ON UPDATE CASCADE");
        if (! $this->existeNoEsquema($tabela, $nome, 'fk')) {
            throw new RuntimeException("create_os_status: não foi possível criar a chave {$nome}; veja o log da aplicação.");
        }
    }

    private function removerFk(string $tabela, string $nome): void
    {
        if ($this->mysql() && $this->existeNoEsquema($tabela, $nome, 'fk')) {
            $this->db->query("ALTER TABLE {$tabela} DROP FOREIGN KEY {$nome}");
        }
    }
}
