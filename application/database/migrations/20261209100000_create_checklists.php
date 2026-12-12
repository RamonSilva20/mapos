<?php

/**
 * Checklists técnicos (Ytech-OS).
 *
 * Reaproveita a estrutura do banco antigo da Ytech (checklist_models,
 * checklist_items, os_checklist, os_checklist_respostas), com os mesmos nomes
 * de tabela e coluna, para os dados antigos continuarem acessíveis.
 *
 * O QUE ESTA MIGRATION CRIA E O QUE ELA APENAS ADAPTA
 *  - Tabela que não existia: é criada e recebe no COMMENT a marca MARCA. Só
 *    as tabelas com essa marca são apagadas pelo down().
 *  - Tabela que já existia (banco antigo): nunca é recriada nem apagada. Recebe
 *    as colunas, índices e chaves que faltam, sem tirar nem alterar dados, e o
 *    down() não mexe nela (as colunas acrescentadas ficam).
 *
 * O QUE MUDA EM RELAÇÃO AO BANCO ANTIGO
 *  - O histórico não depende mais do modelo vivo: os_checklist.snapshot guarda o
 *    modelo e as perguntas da época, e as respostas não têm chave estrangeira
 *    para checklist_items.
 *  - As chaves que apagavam histórico (CASCADE) viram: modelo RESTRICT, usuário
 *    SET NULL (com o nome do técnico guardado), OS RESTRICT. As chaves são
 *    achadas pela ESTRUTURA (tabela, coluna e tabela referenciada), não pelo
 *    nome, então nomes diferentes do esperado também são tratados.
 *  - Etapa, status (rascunho/concluído), tipo de resposta "conformidade",
 *    observação visível ao cliente, categorias cadastráveis.
 *
 * REGISTROS ANTIGOS
 *  - Os registros de os_checklist sem snapshot recebem um snapshot RECONSTRUÍDO
 *    (checklistSnapshotReconstruido): só as perguntas que têm resposta, nada
 *    marcado como visível ao cliente, versão do modelo 0, etapa
 *    'nao_informada' (nada de inventar "entrada"). O snapshot leva a marca
 *    "reconstruido" e a tela avisa. Respostas, datas e técnicos não mudam.
 *
 * EXECUÇÃO
 *  - DDL do MySQL/MariaDB não tem rollback. Por isso cada comando é conferido
 *    (falha vira exceção, mesmo com db_debug desligado), os passos são
 *    idempotentes e, no fim, conferirEstrutura() confirma colunas, índices,
 *    chaves e dados. Se algo falhar, a migration lança exceção, a versão não é
 *    gravada e a execução pode ser repetida depois de corrigir o problema.
 *  - Antes de criar o índice único de respostas, procura duplicidades e, se
 *    houver, para sem alterar dados.
 */
class Migration_create_checklists extends CI_Migration
{
    public const MARCA = 'ytech-os: criada pela migration create_checklists';

    private const CODIGOS_DE_PERMISSAO = ['vChecklist', 'aChecklist', 'eChecklist', 'dChecklist', 'cChecklist'];

    private const CATEGORIAS_INICIAIS = ['Notebook', 'Desktop', 'Videogame', 'Impressora', 'Projetor', 'Equipamentos de rede'];

    /** Em ordem de dependência (a criação segue esta ordem; o down(), a inversa). */
    private const TABELAS = ['checklist_categorias', 'checklist_models', 'checklist_items', 'os_checklist', 'os_checklist_respostas'];

    /** Colunas que o código usa, para a conferência final. */
    private const COLUNAS = [
        'checklist_categorias' => ['idCategoria', 'nome', 'ativo', 'ordem'],
        'checklist_models' => ['idChecklist', 'nomeModelo', 'ativo', 'tipoServico', 'tipoEquipamento', 'dataCadastro', 'dataModificacao', 'etapa', 'descricao', 'versao'],
        'checklist_items' => ['idItem', 'idChecklist', 'nomeItem', 'tipoResposta', 'opcoesResposta', 'obrigatorio', 'ordem', 'grupo', 'visivelCliente'],
        'os_checklist' => ['idOsChecklist', 'idOs', 'idChecklist', 'dataPreenchimento', 'preenchidoPor', 'etapa', 'status', 'dataAtualizacao', 'dataConclusao', 'tecnicoNome', 'concluidoPorNome', 'modeloNome', 'snapshot', 'observacoes'],
        'os_checklist_respostas' => ['idResposta', 'idOsChecklist', 'idItem', 'resposta', 'observacao', 'observacaoCliente', 'dataResposta'],
    ];

    /** @var list<string> */
    private array $criadas = [];

    /** @var list<string> */
    private array $adaptadas = [];

    public function up()
    {
        $this->load->helper('checklist');

        $this->criarTabelas();
        $this->adaptarColunas();
        // Chaves erradas saem antes de mexer nas colunas que elas prendem (ex.: preenchidoPor), e as certas entram depois.
        $this->removerChavesErradas();
        $this->adaptarEnumENulos();
        $this->garantirIndices();
        $this->garantirChaves();
        $this->semearCategorias();
        $this->preservarRegistrosAntigos();
        $this->conferirEstrutura();
        $this->liberarPermissoesAoAdministrador();

        if (function_exists('log_message')) {
            log_message('info', 'create_checklists: criadas [' . implode(', ', $this->criadas) . '], adaptadas [' . implode(', ', $this->adaptadas) . ']');
        }
    }

    /**
     * Desfaz só o que a migration criou: tabelas com a marca no COMMENT.
     * Tabela do banco antigo (sem a marca) e as colunas acrescentadas nela
     * ficam como estão. Recusa-se a apagar tabela marcada que tenha registros
     * (exceto categorias), para um rollback não destruir histórico sem querer.
     */
    public function down()
    {
        $marcadas = array_values(array_filter(array_reverse(self::TABELAS), fn (string $tabela) => $this->tabelaMarcada($tabela)));

        $comDados = [];
        foreach ($marcadas as $tabela) {
            if ($tabela === 'checklist_categorias') {
                continue;
            }
            $total = (int) $this->sql("SELECT COUNT(*) AS total FROM `{$tabela}`")->row()->total;
            if ($total > 0) {
                $comDados[] = "{$tabela} ({$total} registro(s))";
            }
        }
        if ($comDados !== []) {
            throw new RuntimeException('Rollback recusado: há dados em ' . implode(', ', $comDados) . '. Faça backup e esvazie as tabelas conscientemente antes de desfazer.');
        }

        $this->alterarPermissoesDoAdministrador(null);

        foreach ($marcadas as $tabela) {
            $this->sql("DROP TABLE `{$tabela}`");
        }
    }

    // ------------------------------------------------------------------
    // Execução conferida
    // ------------------------------------------------------------------

    /**
     * Executa um comando e lança exceção se falhar. Com db_debug desligado
     * (produção) o CodeIgniter devolve false em silêncio; aqui isso vira erro.
     *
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

    private function indiceExiste(string $tabela, string $indice): bool
    {
        return $this->sql('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?', [$tabela, $indice])->num_rows() > 0;
    }

    /**
     * Chaves estrangeiras da tabela, com a regra de exclusão normalizada
     * (NO ACTION conta como RESTRICT).
     *
     * @return list<array{nome: string, coluna: string, referencia: string, regra: string}>
     */
    private function chavesDa(string $tabela): array
    {
        $linhas = $this->sql(
            'SELECT k.CONSTRAINT_NAME AS nome, k.COLUMN_NAME AS coluna, k.REFERENCED_TABLE_NAME AS referencia, r.DELETE_RULE AS regra
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
             WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL',
            [$tabela]
        )->result_array();

        return array_map(static fn (array $linha) => [
            'nome' => (string) $linha['nome'],
            'coluna' => (string) $linha['coluna'],
            'referencia' => (string) $linha['referencia'],
            'regra' => $linha['regra'] === 'NO ACTION' ? 'RESTRICT' : (string) $linha['regra'],
        ], $linhas);
    }

    // ------------------------------------------------------------------
    // Criação e adaptação
    // ------------------------------------------------------------------

    private function criarTabelas(): void
    {
        $opcoes = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='" . self::MARCA . "'";

        $definicoes = [
            'checklist_categorias' => "CREATE TABLE `checklist_categorias` (
                `idCategoria` INT(11) NOT NULL AUTO_INCREMENT,
                `nome` VARCHAR(100) NOT NULL,
                `ativo` TINYINT(1) NOT NULL DEFAULT 1,
                `ordem` INT(11) NOT NULL DEFAULT 0,
                PRIMARY KEY (`idCategoria`),
                UNIQUE KEY `uq_checklist_categorias_nome` (`nome`)
            ) {$opcoes}",
            'checklist_models' => "CREATE TABLE `checklist_models` (
                `idChecklist` INT(11) NOT NULL AUTO_INCREMENT,
                `nomeModelo` VARCHAR(255) NOT NULL,
                `ativo` TINYINT(1) NOT NULL DEFAULT 1,
                `tipoServico` VARCHAR(255) NULL DEFAULT NULL,
                `tipoEquipamento` VARCHAR(255) NULL DEFAULT NULL,
                `dataCadastro` DATETIME NOT NULL,
                `dataModificacao` DATETIME NOT NULL,
                `etapa` VARCHAR(20) NOT NULL DEFAULT 'qualquer',
                `descricao` TEXT NULL,
                `versao` INT(11) NOT NULL DEFAULT 1,
                PRIMARY KEY (`idChecklist`),
                KEY `idx_checklist_models_ativo_etapa` (`ativo`, `etapa`)
            ) {$opcoes}",
            'checklist_items' => "CREATE TABLE `checklist_items` (
                `idItem` INT(11) NOT NULL AUTO_INCREMENT,
                `idChecklist` INT(11) NOT NULL,
                `nomeItem` VARCHAR(255) NOT NULL,
                `tipoResposta` ENUM('boolean','texto','numero','selecao_unica','selecao_multipla','conformidade') NOT NULL,
                `opcoesResposta` TEXT NULL,
                `obrigatorio` TINYINT(1) NOT NULL DEFAULT 0,
                `ordem` INT(11) NOT NULL DEFAULT 1,
                `grupo` VARCHAR(100) NULL DEFAULT NULL,
                `visivelCliente` TINYINT(1) NOT NULL DEFAULT 1,
                PRIMARY KEY (`idItem`),
                KEY `fk_checklist_items_model` (`idChecklist`),
                CONSTRAINT `fk_checklist_items_model` FOREIGN KEY (`idChecklist`) REFERENCES `checklist_models` (`idChecklist`) ON DELETE CASCADE ON UPDATE CASCADE
            ) {$opcoes}",
            'os_checklist' => "CREATE TABLE `os_checklist` (
                `idOsChecklist` INT(11) NOT NULL AUTO_INCREMENT,
                `idOs` INT(11) NOT NULL,
                `idChecklist` INT(11) NOT NULL,
                `dataPreenchimento` DATETIME NOT NULL,
                `preenchidoPor` INT(11) NULL DEFAULT NULL,
                `etapa` VARCHAR(20) NOT NULL DEFAULT 'nao_informada',
                `status` ENUM('rascunho','concluido') NOT NULL DEFAULT 'rascunho',
                `dataAtualizacao` DATETIME NULL DEFAULT NULL,
                `dataConclusao` DATETIME NULL DEFAULT NULL,
                `tecnicoNome` VARCHAR(100) NULL DEFAULT NULL,
                `concluidoPorNome` VARCHAR(100) NULL DEFAULT NULL,
                `modeloNome` VARCHAR(255) NULL DEFAULT NULL,
                `snapshot` LONGTEXT NULL,
                `observacoes` TEXT NULL,
                PRIMARY KEY (`idOsChecklist`),
                KEY `fk_os_checklist_os` (`idOs`),
                KEY `fk_os_checklist_model` (`idChecklist`),
                KEY `fk_os_checklist_user` (`preenchidoPor`),
                KEY `idx_os_checklist_os_etapa` (`idOs`, `etapa`, `status`),
                CONSTRAINT `fk_os_checklist_os` FOREIGN KEY (`idOs`) REFERENCES `os` (`idOs`) ON DELETE RESTRICT ON UPDATE CASCADE,
                CONSTRAINT `fk_os_checklist_model` FOREIGN KEY (`idChecklist`) REFERENCES `checklist_models` (`idChecklist`) ON DELETE RESTRICT ON UPDATE CASCADE,
                CONSTRAINT `fk_os_checklist_user` FOREIGN KEY (`preenchidoPor`) REFERENCES `usuarios` (`idUsuarios`) ON DELETE SET NULL ON UPDATE CASCADE
            ) {$opcoes}",
            // Sem chave para checklist_items: a pergunta da época está no snapshot, e idItem só a identifica lá.
            'os_checklist_respostas' => "CREATE TABLE `os_checklist_respostas` (
                `idResposta` INT(11) NOT NULL AUTO_INCREMENT,
                `idOsChecklist` INT(11) NOT NULL,
                `idItem` INT(11) NOT NULL,
                `resposta` TEXT NOT NULL,
                `observacao` TEXT NULL,
                `observacaoCliente` TINYINT(1) NOT NULL DEFAULT 0,
                `dataResposta` DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (`idResposta`),
                UNIQUE KEY `uq_resposta_item` (`idOsChecklist`, `idItem`),
                CONSTRAINT `fk_resposta_os_checklist` FOREIGN KEY (`idOsChecklist`) REFERENCES `os_checklist` (`idOsChecklist`) ON DELETE CASCADE ON UPDATE CASCADE
            ) {$opcoes}",
        ];

        foreach (self::TABELAS as $tabela) {
            if ($this->tabelaExiste($tabela)) {
                // Já existia: ou veio do banco antigo, ou foi criada por uma execução anterior desta migration.
                if ($this->tabelaMarcada($tabela)) {
                    $this->criadas[] = $tabela;
                } else {
                    $this->adaptadas[] = $tabela;
                }

                continue;
            }

            $this->sql($definicoes[$tabela]);
            $this->criadas[] = $tabela;
        }
    }

    /**
     * Colunas que as tabelas do banco antigo não têm. Entram com um valor
     * inicial que NÃO inventa nada para as linhas existentes (etapa
     * 'nao_informada', visível ao cliente 0) e depois o padrão definitivo.
     */
    private function adaptarColunas(): void
    {
        // [tabela => [coluna => [definição inicial, padrão definitivo ou null]]]
        $colunas = [
            'checklist_models' => [
                'etapa' => ["VARCHAR(20) NOT NULL DEFAULT 'qualquer'", null],
                'descricao' => ['TEXT NULL', null],
                'versao' => ['INT(11) NOT NULL DEFAULT 1', null],
            ],
            'checklist_items' => [
                'grupo' => ['VARCHAR(100) NULL DEFAULT NULL', null],
                'visivelCliente' => ['TINYINT(1) NOT NULL DEFAULT 0', '1'],
            ],
            'os_checklist' => [
                'etapa' => ["VARCHAR(20) NOT NULL DEFAULT 'nao_informada'", null],
                // Registros do banco antigo estavam todos preenchidos: entram concluídos.
                'status' => ["ENUM('rascunho','concluido') NOT NULL DEFAULT 'concluido'", "'rascunho'"],
                'dataAtualizacao' => ['DATETIME NULL DEFAULT NULL', null],
                'dataConclusao' => ['DATETIME NULL DEFAULT NULL', null],
                'tecnicoNome' => ['VARCHAR(100) NULL DEFAULT NULL', null],
                'concluidoPorNome' => ['VARCHAR(100) NULL DEFAULT NULL', null],
                'modeloNome' => ['VARCHAR(255) NULL DEFAULT NULL', null],
                'snapshot' => ['LONGTEXT NULL', null],
                'observacoes' => ['TEXT NULL', null],
            ],
            'os_checklist_respostas' => [
                'observacao' => ['TEXT NULL', null],
                'observacaoCliente' => ['TINYINT(1) NOT NULL DEFAULT 0', null],
                'dataResposta' => ['DATETIME NULL DEFAULT NULL', null],
            ],
        ];

        foreach ($colunas as $tabela => $definicoes) {
            foreach ($definicoes as $coluna => [$definicao, $padraoFinal]) {
                if ($this->colunaExiste($tabela, $coluna)) {
                    continue;
                }

                $this->sql("ALTER TABLE `{$tabela}` ADD COLUMN `{$coluna}` {$definicao}");
                if ($padraoFinal !== null) {
                    $this->sql("ALTER TABLE `{$tabela}` ALTER COLUMN `{$coluna}` SET DEFAULT {$padraoFinal}");
                }
            }
        }
    }

    /**
     * Tipo "conformidade" no enum, acrescentado aos valores que a tabela já tem
     * (sem trocar a lista inteira), e técnico anulável.
     */
    private function adaptarEnumENulos(): void
    {
        $tipo = $this->sql("SELECT COLUMN_TYPE AS tipo, IS_NULLABLE AS anulavel FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'checklist_items' AND COLUMN_NAME = 'tipoResposta'")->row();
        if ($tipo !== null && ! str_contains((string) $tipo->tipo, "'conformidade'")) {
            preg_match_all("/'((?:[^']|'')*)'/", (string) $tipo->tipo, $valores);
            $lista = array_merge($valores[1], ['conformidade']);
            $enum = implode(',', array_map(static fn (string $valor) => "'" . $valor . "'", $lista));
            $this->sql("ALTER TABLE `checklist_items` MODIFY `tipoResposta` ENUM({$enum}) " . ($tipo->anulavel === 'YES' ? 'NULL' : 'NOT NULL'));
        }

        $tecnico = $this->sql("SELECT COLUMN_TYPE AS tipo, IS_NULLABLE AS anulavel FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'os_checklist' AND COLUMN_NAME = 'preenchidoPor'")->row();
        if ($tecnico !== null && $tecnico->anulavel === 'NO') {
            $this->sql("ALTER TABLE `os_checklist` MODIFY `preenchidoPor` {$tecnico->tipo} NULL DEFAULT NULL");
        }
    }

    private function garantirIndices(): void
    {
        if (! $this->indiceExiste('checklist_models', 'idx_checklist_models_ativo_etapa')) {
            $this->sql('ALTER TABLE `checklist_models` ADD KEY `idx_checklist_models_ativo_etapa` (`ativo`, `etapa`)');
        }
        if (! $this->indiceExiste('os_checklist', 'idx_os_checklist_os_etapa')) {
            $this->sql('ALTER TABLE `os_checklist` ADD KEY `idx_os_checklist_os_etapa` (`idOs`, `etapa`, `status`)');
        }

        if (! $this->indiceExiste('os_checklist_respostas', 'uq_resposta_item')) {
            $duplicadas = $this->sql('SELECT idOsChecklist, idItem, COUNT(*) AS total FROM os_checklist_respostas GROUP BY idOsChecklist, idItem HAVING COUNT(*) > 1 LIMIT 5')->result_array();
            if ($duplicadas !== []) {
                $exemplos = implode('; ', array_map(static fn (array $linha) => "checklist {$linha['idOsChecklist']} / item {$linha['idItem']} ({$linha['total']}x)", $duplicadas));

                throw new RuntimeException('Existem respostas duplicadas em os_checklist_respostas (' . $exemplos . '). A migration não altera dados: resolva as duplicidades e rode de novo.');
            }
            $this->sql('ALTER TABLE `os_checklist_respostas` ADD UNIQUE KEY `uq_resposta_item` (`idOsChecklist`, `idItem`)');
        }
    }

    /**
     * As chaves estrangeiras que o módulo exige, com a regra de exclusão.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>  tabela, coluna, referência, coluna referenciada, regra, nome
     */
    private function chavesEsperadas(): array
    {
        return [
            ['checklist_items', 'idChecklist', 'checklist_models', 'idChecklist', 'CASCADE', 'fk_checklist_items_model'],
            ['os_checklist', 'idOs', 'os', 'idOs', 'RESTRICT', 'fk_os_checklist_os'],
            ['os_checklist', 'idChecklist', 'checklist_models', 'idChecklist', 'RESTRICT', 'fk_os_checklist_model'],
            ['os_checklist', 'preenchidoPor', 'usuarios', 'idUsuarios', 'SET NULL', 'fk_os_checklist_user'],
            ['os_checklist_respostas', 'idOsChecklist', 'os_checklist', 'idOsChecklist', 'CASCADE', 'fk_resposta_os_checklist'],
        ];
    }

    /**
     * Fase 1, pela estrutura (tabela, coluna e tabela referenciada; o nome não
     * importa): remove a chave com a regra errada ou repetida e toda chave de
     * os_checklist_respostas.idItem para checklist_items (a resposta não pode
     * depender do item vivo do modelo).
     */
    private function removerChavesErradas(): void
    {
        foreach ($this->chavesEsperadas() as [$tabela, $coluna, $referencia, , $regra]) {
            $certaMantida = false;
            foreach ($this->chavesDa($tabela) as $chave) {
                if ($chave['coluna'] !== $coluna || $chave['referencia'] !== $referencia) {
                    continue;
                }

                if ($chave['regra'] === $regra && ! $certaMantida) {
                    $certaMantida = true;

                    continue;
                }

                $this->sql("ALTER TABLE `{$tabela}` DROP FOREIGN KEY `{$chave['nome']}`");
            }
        }

        foreach ($this->chavesDa('os_checklist_respostas') as $chave) {
            if ($chave['coluna'] === 'idItem' && $chave['referencia'] === 'checklist_items') {
                $this->sql("ALTER TABLE `os_checklist_respostas` DROP FOREIGN KEY `{$chave['nome']}`");
            }
        }
    }

    /** Fase 3: cria as chaves que faltam (depois de a coluna do técnico aceitar NULL). */
    private function garantirChaves(): void
    {
        foreach ($this->chavesEsperadas() as [$tabela, $coluna, $referencia, $colunaReferencia, $regra, $nome]) {
            $existe = array_filter($this->chavesDa($tabela), static fn (array $chave) => $chave['coluna'] === $coluna && $chave['referencia'] === $referencia && $chave['regra'] === $regra);
            if ($existe === []) {
                $this->sql("ALTER TABLE `{$tabela}` ADD CONSTRAINT `{$nome}` FOREIGN KEY (`{$coluna}`) REFERENCES `{$referencia}` (`{$colunaReferencia}`) ON DELETE {$regra} ON UPDATE CASCADE");
            }
        }
    }

    private function semearCategorias(): void
    {
        foreach (self::CATEGORIAS_INICIAIS as $posicao => $nome) {
            $this->sql('INSERT IGNORE INTO `checklist_categorias` (`nome`, `ativo`, `ordem`) VALUES (?, 1, ?)', [$nome, $posicao + 1]);
        }
    }

    /**
     * Snapshot reconstruído para os registros do banco antigo (ver o cabeçalho).
     * Só toca em linhas sem snapshot; o resto da linha e as respostas ficam
     * como estavam. O nome do técnico vem de usuarios e o do modelo de
     * checklist_models, só quando a linha ainda não tem.
     */
    private function preservarRegistrosAntigos(): void
    {
        $ultimo = 0;

        do {
            $linhas = $this->sql(
                "SELECT idOsChecklist, idChecklist, preenchidoPor, modeloNome, tecnicoNome FROM os_checklist WHERE (snapshot IS NULL OR snapshot = '') AND idOsChecklist > ? ORDER BY idOsChecklist ASC LIMIT 200",
                [$ultimo]
            )->result_array();

            foreach ($linhas as $linha) {
                $ultimo = (int) $linha['idOsChecklist'];

                $modelo = $this->sql('SELECT * FROM checklist_models WHERE idChecklist = ?', [(int) $linha['idChecklist']])->row_array();
                $itens = $modelo ? $this->sql('SELECT * FROM checklist_items WHERE idChecklist = ?', [(int) $linha['idChecklist']])->result_array() : [];
                $ids = array_column($this->sql('SELECT idItem FROM os_checklist_respostas WHERE idOsChecklist = ?', [$ultimo])->result_array(), 'idItem');

                $snapshot = json_encode(checklistSnapshotReconstruido($modelo ?: null, $itens, $ids), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

                $tecnico = $linha['tecnicoNome'];
                if (($tecnico === null || $tecnico === '') && $linha['preenchidoPor'] !== null) {
                    $usuario = $this->sql('SELECT nome FROM usuarios WHERE idUsuarios = ?', [(int) $linha['preenchidoPor']])->row();
                    $tecnico = $usuario ? mb_substr((string) $usuario->nome, 0, 100) : null;
                }
                $nomeDoModelo = ($linha['modeloNome'] === null || $linha['modeloNome'] === '') && $modelo ? $modelo['nomeModelo'] : $linha['modeloNome'];

                $this->sql(
                    "UPDATE os_checklist SET snapshot = ?, tecnicoNome = ?, modeloNome = ? WHERE idOsChecklist = ? AND (snapshot IS NULL OR snapshot = '')",
                    [$snapshot, $tecnico, $nomeDoModelo, $ultimo]
                );
            }
        } while ($linhas !== []);
    }

    /**
     * Só a conferência completa autoriza o fim da migration (e a concessão das
     * permissões). Lista todos os problemas de uma vez.
     */
    private function conferirEstrutura(): void
    {
        $problemas = [];

        foreach (self::COLUNAS as $tabela => $colunas) {
            if (! $this->tabelaExiste($tabela)) {
                $problemas[] = "tabela {$tabela} ausente";

                continue;
            }
            foreach ($colunas as $coluna) {
                if (! $this->colunaExiste($tabela, $coluna)) {
                    $problemas[] = "coluna {$tabela}.{$coluna} ausente";
                }
            }
        }

        if ($problemas === []) {
            $tipo = $this->sql("SELECT COLUMN_TYPE AS tipo FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'checklist_items' AND COLUMN_NAME = 'tipoResposta'")->row();
            if (! str_contains((string) ($tipo->tipo ?? ''), "'conformidade'")) {
                $problemas[] = "enum checklist_items.tipoResposta sem 'conformidade'";
            }

            $tecnico = $this->sql("SELECT IS_NULLABLE AS anulavel FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'os_checklist' AND COLUMN_NAME = 'preenchidoPor'")->row();
            if (($tecnico->anulavel ?? 'NO') !== 'YES') {
                $problemas[] = 'os_checklist.preenchidoPor não aceita NULL';
            }

            foreach ([['checklist_models', 'idx_checklist_models_ativo_etapa'], ['os_checklist', 'idx_os_checklist_os_etapa'], ['os_checklist_respostas', 'uq_resposta_item']] as [$tabela, $indice]) {
                if (! $this->indiceExiste($tabela, $indice)) {
                    $problemas[] = "índice {$tabela}.{$indice} ausente";
                }
            }

            foreach ($this->chavesEsperadas() as [$tabela, $coluna, $referencia, , $regra]) {
                $achadas = array_filter($this->chavesDa($tabela), static fn (array $chave) => $chave['coluna'] === $coluna && $chave['referencia'] === $referencia);
                $regras = array_column($achadas, 'regra');
                if ($regras !== [$regra]) {
                    $problemas[] = "chave {$tabela}.{$coluna} → {$referencia} esperada com ON DELETE {$regra}, encontrada: " . ($regras === [] ? 'nenhuma' : implode('+', $regras));
                }
            }
            foreach ($this->chavesDa('os_checklist_respostas') as $chave) {
                if ($chave['coluna'] === 'idItem') {
                    $problemas[] = "os_checklist_respostas.idItem ainda tem chave estrangeira ({$chave['nome']})";
                }
            }

            $semSnapshot = (int) $this->sql("SELECT COUNT(*) AS total FROM os_checklist WHERE snapshot IS NULL OR snapshot = ''")->row()->total;
            if ($semSnapshot > 0) {
                $problemas[] = "{$semSnapshot} registro(s) de os_checklist sem snapshot";
            }
        }

        if ($problemas !== []) {
            throw new RuntimeException('Migration create_checklists incompleta: ' . implode('; ', $problemas) . '. As permissões não foram concedidas; corrija e execute de novo (a migration é repetível).');
        }
    }

    // ------------------------------------------------------------------
    // Permissões
    // ------------------------------------------------------------------

    /**
     * O grupo Administrador (idPermissao 1) não tem atalho no código: as
     * permissões novas precisam estar na linha dele para o menu aparecer.
     */
    private function liberarPermissoesAoAdministrador(): void
    {
        $this->alterarPermissoesDoAdministrador(1);
    }

    private function alterarPermissoesDoAdministrador(?int $valor): void
    {
        $this->load->helper('general');

        $grupo = $this->sql('SELECT permissoes FROM permissoes WHERE idPermissao = 1')->row();
        if ($grupo === null) {
            return;
        }

        $mapa = json_decode_legacy((string) $grupo->permissoes);
        if (! is_array($mapa)) {
            throw new RuntimeException('Não foi possível ler as permissões do grupo Administrador; elas não foram alteradas.');
        }

        foreach (self::CODIGOS_DE_PERMISSAO as $codigo) {
            if ($valor === null) {
                unset($mapa[$codigo]);
            } else {
                $mapa[$codigo] = $valor;
            }
        }

        $this->sql('UPDATE permissoes SET permissoes = ? WHERE idPermissao = 1', [json_encode($mapa)]);
    }
}
