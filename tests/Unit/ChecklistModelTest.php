<?php

require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'checklist_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'armazenamento_helper.php';
require_once APPPATH . 'models' . DIRECTORY_SEPARATOR . 'Checklists_model.php';

/**
 * Banco de teste que se comporta como o MySQL num ponto que importa: o
 * affected_rows() de um UPDATE que não muda nenhum valor é 0. É o caso de
 * salvar duas vezes no mesmo segundo sem mexer em nada. Tudo o mais é
 * repassado ao banco real do teste.
 */
final class ChecklistBancoComAffectedRowsZerado
{
    public function __construct(private object $real)
    {
    }

    public function affected_rows(): int
    {
        return 0;
    }

    public function __get(string $nome)
    {
        return $this->real->{$nome};
    }

    public function __set(string $nome, $valor): void
    {
        $this->real->{$nome} = $valor;
    }

    public function __call(string $metodo, array $argumentos)
    {
        return $this->real->{$metodo}(...$argumentos);
    }
}

/**
 * Model dos checklists: primeiro salvamento e salvamentos seguidos (mesmo
 * segundo), conclusão e imutabilidade, exclusão de rascunho, falha com
 * rollback, snapshot (gravado e reconstruído) e proteção do histórico na
 * exclusão de OS.
 *
 * Roda em SQLite em memória, com o esquema montado abaixo (as colunas que o
 * model usa). O DDL da migration, que é MySQL, é testado em
 * ChecklistMigrationTest.
 */
final class ChecklistModelTest extends MaposTestCase
{
    private Checklists_model $model;

    private string $raiz;

    private ?string $storageAnterior;

    protected function setUp(): void
    {
        parent::setUp();

        $this->raiz = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mapos-checklist-' . bin2hex(random_bytes(4));
        $this->storageAnterior = $_ENV['STORAGE_PATH'] ?? null;
        $_ENV['STORAGE_PATH'] = $this->raiz;

        foreach ($this->esquema() as $comando) {
            $this->db->query($comando);
        }

        $this->model = $this->modeloCom($this->db);
    }

    protected function tearDown(): void
    {
        if ($this->storageAnterior === null) {
            unset($_ENV['STORAGE_PATH']);
        } else {
            $_ENV['STORAGE_PATH'] = $this->storageAnterior;
        }
        $this->apagar($this->raiz);

        parent::tearDown();
    }

    private function modeloCom(object $db): Checklists_model
    {
        $model = $this->makeInstance(Checklists_model::class);
        $model->db = $db;

        return $model;
    }

    /** @return list<string> */
    private function esquema(): array
    {
        return [
            'CREATE TABLE checklist_models (idChecklist INTEGER PRIMARY KEY AUTOINCREMENT, nomeModelo TEXT NOT NULL, ativo INTEGER NOT NULL DEFAULT 1, tipoServico TEXT, tipoEquipamento TEXT, dataCadastro TEXT NOT NULL, dataModificacao TEXT NOT NULL, etapa TEXT NOT NULL DEFAULT \'qualquer\', descricao TEXT, versao INTEGER NOT NULL DEFAULT 1)',
            'CREATE TABLE checklist_items (idItem INTEGER PRIMARY KEY AUTOINCREMENT, idChecklist INTEGER NOT NULL, nomeItem TEXT NOT NULL, tipoResposta TEXT NOT NULL, opcoesResposta TEXT, obrigatorio INTEGER NOT NULL DEFAULT 0, ordem INTEGER NOT NULL DEFAULT 1, grupo TEXT, visivelCliente INTEGER NOT NULL DEFAULT 1, permiteFoto INTEGER NOT NULL DEFAULT 0)',
            'CREATE TABLE os_checklist (idOsChecklist INTEGER PRIMARY KEY AUTOINCREMENT, idOs INTEGER NOT NULL, idChecklist INTEGER NOT NULL, dataPreenchimento TEXT NOT NULL, preenchidoPor INTEGER, etapa TEXT NOT NULL DEFAULT \'nao_informada\', status TEXT NOT NULL DEFAULT \'rascunho\', dataAtualizacao TEXT, dataConclusao TEXT, tecnicoNome TEXT, concluidoPorNome TEXT, modeloNome TEXT, snapshot TEXT, observacoes TEXT)',
            'CREATE TABLE os_checklist_respostas (idResposta INTEGER PRIMARY KEY AUTOINCREMENT, idOsChecklist INTEGER NOT NULL, idItem INTEGER NOT NULL, resposta TEXT NOT NULL, observacao TEXT, observacaoCliente INTEGER NOT NULL DEFAULT 0, dataResposta TEXT, UNIQUE (idOsChecklist, idItem))',
            'CREATE TABLE os_checklist_anexos (idAnexo INTEGER PRIMARY KEY AUTOINCREMENT, idOsChecklist INTEGER NOT NULL, idItem INTEGER, anexo TEXT NOT NULL, thumb TEXT, path TEXT NOT NULL, enviadoPor INTEGER, enviadoPorNome TEXT, dataEnvio TEXT NOT NULL)',
        ];
    }

    /** @return array{nome: string, etapa: string, categoria: ?string, descricao: ?string, ativo: bool} */
    private function dadosDoModelo(string $nome = 'Notebook entrada'): array
    {
        return ['nome' => $nome, 'etapa' => 'entrada', 'categoria' => 'Notebook', 'descricao' => null, 'ativo' => true];
    }

    /** @return list<array<string, mixed>> */
    private function itensDoModelo(): array
    {
        return checklistItensDoPost([
            ['nome' => 'Tela', 'tipo' => 'conformidade', 'ordem' => '1', 'obrigatorio' => '1', 'permiteFoto' => '1'],
            ['nome' => 'Número de série', 'tipo' => 'texto', 'ordem' => '2'],
        ])['itens'];
    }

    private function modeloPronto(): int
    {
        $id = $this->model->salvarModelo(null, $this->dadosDoModelo(), $this->itensDoModelo());
        $this->assertNotNull($id);

        return $id;
    }

    /** Inicia um checklist e devolve [id do preenchimento, ids dos itens do snapshot]. */
    private function checklistIniciado(int $idOs = 10): array
    {
        $idModelo = $this->modeloPronto();
        $id = $this->model->iniciar($idOs, $idModelo, 'entrada', 5, 'Técnica Ana');
        $this->assertNotNull($id);

        $snapshot = checklistSnapshotDecodificar($this->model->getPreenchimento($id)->snapshot);

        return [$id, array_column($snapshot['itens'], 'id')];
    }

    private function linhaDoChecklist(int $id): object
    {
        return $this->db->where('idOsChecklist', $id)->get('os_checklist')->row();
    }

    private function totalDeRespostas(int $id): int
    {
        return $this->db->where('idOsChecklist', $id)->count_all_results('os_checklist_respostas');
    }

    private function resposta(string $valor, ?string $observacao = null, bool $observacaoCliente = false): array
    {
        return ['resposta' => $valor, 'observacao' => $observacao, 'observacaoCliente' => $observacaoCliente];
    }

    // --- Início e snapshot --------------------------------------------------

    public function testIniciarGravaOSnapshotDaEpoca(): void
    {
        [$id, $itens] = $this->checklistIniciado();
        $linha = $this->linhaDoChecklist($id);

        $this->assertSame('rascunho', $linha->status);
        $this->assertSame('entrada', $linha->etapa);
        $this->assertSame('Técnica Ana', $linha->tecnicoNome);
        $this->assertSame('Notebook entrada', $linha->modeloNome);
        $this->assertCount(2, $itens);
    }

    public function testEditarOModeloDepoisNaoMudaOChecklistJaIniciado(): void
    {
        [$id] = $this->checklistIniciado();
        $idModelo = (int) $this->linhaDoChecklist($id)->idChecklist;
        $antes = $this->linhaDoChecklist($id)->snapshot;

        $novos = checklistItensDoPost([['nome' => 'Item totalmente novo', 'tipo' => 'numero']])['itens'];
        $this->assertSame($idModelo, $this->model->salvarModelo($idModelo, $this->dadosDoModelo('Nome trocado'), $novos));

        $this->assertSame($antes, $this->linhaDoChecklist($id)->snapshot, 'o snapshot da época não muda');
        $this->assertSame('Notebook entrada', $this->linhaDoChecklist($id)->modeloNome);
        $this->assertSame(2, (int) $this->model->getModelo($idModelo)->versao, 'a versão do modelo sobe');
    }

    public function testIniciarReaproveitaORascunhoDaMesmaEtapaEModelo(): void
    {
        [$id] = $this->checklistIniciado();
        $idModelo = (int) $this->linhaDoChecklist($id)->idChecklist;

        $this->assertSame($id, $this->model->iniciar(10, $idModelo, 'entrada', 5, 'Técnica Ana'));
        $this->assertSame(1, $this->db->count_all_results('os_checklist'));
    }

    public function testNaoIniciaComModeloInativoOuDeOutraEtapa(): void
    {
        $idModelo = $this->modeloPronto();

        $this->assertNull($this->model->iniciar(10, $idModelo, 'saida', 5, 'Ana'), 'o modelo é só de entrada');

        $this->db->where('idChecklist', $idModelo)->update('checklist_models', ['ativo' => 0]);
        $this->assertNull($this->model->iniciar(10, $idModelo, 'entrada', 5, 'Ana'), 'modelo inativo');
    }

    // --- Rascunho: primeiro salvamento e salvamentos seguidos ---------------

    public function testPrimeiroSalvamentoImediatoAposIniciarFunciona(): void
    {
        [$id] = $this->checklistIniciado();

        // Nada mudou desde o início (mesmo segundo, sem respostas, sem observação).
        $this->assertTrue($this->model->salvarPreenchimento($id, [], null, false, 'Ana'));
        $this->assertSame('rascunho', $this->linhaDoChecklist($id)->status);
    }

    public function testSalvamentosSeguidosNoMesmoSegundoSemMudarNadaFuncionam(): void
    {
        [$id, $itens] = $this->checklistIniciado();
        $respostas = [$itens[0] => $this->resposta('conforme', 'ok')];

        $this->assertTrue($this->model->salvarPreenchimento($id, $respostas, 'geral', false, 'Ana'));
        $this->assertTrue($this->model->salvarPreenchimento($id, $respostas, 'geral', false, 'Ana'));
        $this->assertTrue($this->model->salvarPreenchimento($id, $respostas, 'geral', false, 'Ana'));

        $this->assertSame(1, $this->totalDeRespostas($id), 'sem duplicar respostas');
        $this->assertSame('geral', $this->linhaDoChecklist($id)->observacoes);
    }

    public function testSalvarNaoDependeDoAffectedRowsDoBanco(): void
    {
        // O MySQL devolve 0 quando o UPDATE não altera valores. Com um banco que
        // sempre devolve 0, o salvamento tem de continuar dando certo.
        $model = $this->modeloCom(new ChecklistBancoComAffectedRowsZerado($this->db));
        [$id, $itens] = $this->checklistIniciado();
        $respostas = [$itens[0] => $this->resposta('conforme')];

        $this->assertTrue($model->salvarPreenchimento($id, $respostas, null, false, 'Ana'));
        $this->assertTrue($model->salvarPreenchimento($id, $respostas, null, false, 'Ana'));
        $this->assertTrue($model->salvarPreenchimento($id, $respostas, null, true, 'Ana'), 'e a conclusão também');
        $this->assertSame('concluido', $this->linhaDoChecklist($id)->status);
    }

    public function testSalvarSubstituiAsRespostasAnteriores(): void
    {
        [$id, $itens] = $this->checklistIniciado();

        $this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('conforme'), $itens[1] => $this->resposta('ABC')], null, false, 'Ana');
        $this->assertSame(2, $this->totalDeRespostas($id));

        $this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('nao_conforme', 'trinca', true)], null, false, 'Ana');

        $respostas = $this->model->getRespostas($id);
        $this->assertCount(1, $respostas);
        $this->assertSame('nao_conforme', $respostas[$itens[0]]['resposta']);
        $this->assertSame('trinca', $respostas[$itens[0]]['observacao']);
        $this->assertSame(1, (int) $respostas[$itens[0]]['observacaoCliente']);
    }

    public function testSalvarEmChecklistInexistenteFalha(): void
    {
        $this->assertFalse($this->model->salvarPreenchimento(999, [], null, false, 'Ana'));
    }

    // --- Conclusão e imutabilidade ------------------------------------------

    public function testConcluirFechaOChecklistEIdentificaQuemConcluiu(): void
    {
        [$id, $itens] = $this->checklistIniciado();

        $this->assertTrue($this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('conforme')], 'fim', true, 'Bruno'));

        $linha = $this->linhaDoChecklist($id);
        $this->assertSame('concluido', $linha->status);
        $this->assertSame('Bruno', $linha->concluidoPorNome);
        $this->assertSame('Técnica Ana', $linha->tecnicoNome, 'quem iniciou continua registrado');
        $this->assertNotNull($linha->dataConclusao);
    }

    public function testConcluidoNaoMudaMaisNemPorSalvarNemPorExcluir(): void
    {
        [$id, $itens] = $this->checklistIniciado();
        $this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('conforme', 'original')], 'obs original', true, 'Bruno');

        $this->assertFalse($this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('nao_conforme', 'adulterada')], 'adulterada', false, 'Carla'));
        $this->assertFalse($this->model->salvarPreenchimento($id, [], null, true, 'Carla'), 'nem reconcluir');
        $this->assertNull($this->model->excluirRascunho($id), 'concluído não é excluído');

        $respostas = $this->model->getRespostas($id);
        $this->assertSame('conforme', $respostas[$itens[0]]['resposta']);
        $this->assertSame('original', $respostas[$itens[0]]['observacao']);
        $this->assertSame('obs original', $this->linhaDoChecklist($id)->observacoes);
        $this->assertSame('Bruno', $this->linhaDoChecklist($id)->concluidoPorNome);
    }

    // --- Exclusão de rascunho -----------------------------------------------

    public function testExcluirRascunhoRemoveRespostasEFotosEDevolveAsFotos(): void
    {
        [$id, $itens] = $this->checklistIniciado();
        $this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('conforme')], null, false, 'Ana');
        $this->model->adicionarFoto(['idOsChecklist' => $id, 'idItem' => $itens[0], 'anexo' => 'a.jpg', 'thumb' => 't_a.jpg', 'path' => 'checklists/x', 'enviadoPor' => 5, 'enviadoPorNome' => 'Ana']);
        $this->model->adicionarFoto(['idOsChecklist' => $id, 'idItem' => null, 'anexo' => 'b.jpg', 'thumb' => '', 'path' => 'checklists/x', 'enviadoPor' => 5, 'enviadoPorNome' => 'Ana']);

        $fotos = $this->model->excluirRascunho($id);

        $this->assertIsArray($fotos);
        $this->assertSame(['a.jpg', 'b.jpg'], array_map(static fn ($f) => $f->anexo, $fotos));
        $this->assertNull($this->model->getPreenchimento($id));
        $this->assertSame(0, $this->totalDeRespostas($id));
        $this->assertSame(0, $this->db->count_all_results('os_checklist_anexos'));
    }

    public function testExcluirRascunhoInexistenteDevolveNull(): void
    {
        $this->assertNull($this->model->excluirRascunho(12345));
    }

    // --- Falha e rollback ---------------------------------------------------

    private function armarFalhaNaResposta(int $idItem): void
    {
        $this->db->query("CREATE TRIGGER falha_resposta BEFORE INSERT ON os_checklist_respostas WHEN NEW.idItem = {$idItem} BEGIN SELECT RAISE(ABORT, 'falha simulada'); END");
    }

    /** Roda $acao com os avisos do SQLite3 (que o PHP emite como warning) silenciados. */
    private function semAvisosDoSqlite(callable $acao)
    {
        set_error_handler(static fn () => true, E_WARNING);

        try {
            return $acao();
        } finally {
            restore_error_handler();
        }
    }

    public function testFalhaNoMeioDoSalvamentoDesfazTudo(): void
    {
        [$id, $itens] = $this->checklistIniciado();
        $this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('conforme', 'anterior')], 'anterior', false, 'Ana');
        $this->armarFalhaNaResposta(999);

        $resultado = $this->semAvisosDoSqlite(fn () => $this->model->salvarPreenchimento(
            $id,
            [$itens[0] => $this->resposta('nao_conforme', 'nova'), 999 => $this->resposta('x')],
            'nova',
            true,
            'Bruno'
        ));

        $this->assertFalse($resultado);
        $linha = $this->linhaDoChecklist($id);
        $this->assertSame('rascunho', $linha->status, 'a conclusão foi desfeita');
        $this->assertSame('anterior', $linha->observacoes);
        $this->assertNull($linha->concluidoPorNome);
        $respostas = $this->model->getRespostas($id);
        $this->assertCount(1, $respostas, 'as respostas anteriores continuam');
        $this->assertSame('conforme', $respostas[$itens[0]]['resposta']);
        $this->assertTrue($this->db->db_debug, 'o db_debug volta ao valor original');
    }

    public function testFalhaPorExcecaoTambemDesfazTudo(): void
    {
        // O driver SQLite3 também pode lançar exceção em vez de só avisar.
        [$id, $itens] = $this->checklistIniciado();
        $this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('conforme')], null, false, 'Ana');
        $this->armarFalhaNaResposta(999);
        $this->db->conn_id->enableExceptions(true);

        $resultado = $this->model->salvarPreenchimento($id, [999 => $this->resposta('x')], null, true, 'Bruno');

        $this->assertFalse($resultado);
        $this->assertSame('rascunho', $this->linhaDoChecklist($id)->status);
        $this->assertSame('conforme', $this->model->getRespostas($id)[$itens[0]]['resposta']);
    }

    public function testFalhaAoSalvarModeloNaoDeixaModeloPelaMetade(): void
    {
        $this->db->query("CREATE TRIGGER falha_item BEFORE INSERT ON checklist_items WHEN NEW.nomeItem = 'FALHA' BEGIN SELECT RAISE(ABORT, 'falha simulada'); END");
        $itens = checklistItensDoPost([['nome' => 'Bom', 'tipo' => 'texto'], ['nome' => 'FALHA', 'tipo' => 'texto']])['itens'];

        $id = $this->semAvisosDoSqlite(fn () => $this->model->salvarModelo(null, $this->dadosDoModelo(), $itens));

        $this->assertNull($id);
        $this->assertSame(0, $this->db->count_all_results('checklist_models'));
        $this->assertSame(0, $this->db->count_all_results('checklist_items'));
    }

    public function testFalhaAoEditarModeloMantemOModeloAntigo(): void
    {
        $idModelo = $this->modeloPronto();
        $this->db->query("CREATE TRIGGER falha_item BEFORE INSERT ON checklist_items WHEN NEW.nomeItem = 'FALHA' BEGIN SELECT RAISE(ABORT, 'falha simulada'); END");
        $itens = checklistItensDoPost([['nome' => 'FALHA', 'tipo' => 'texto']])['itens'];

        $resultado = $this->semAvisosDoSqlite(fn () => $this->model->salvarModelo($idModelo, $this->dadosDoModelo('Nome que não deve ficar'), $itens));

        $this->assertNull($resultado);
        $modelo = $this->model->getModelo($idModelo);
        $this->assertSame('Notebook entrada', $modelo->nomeModelo);
        $this->assertSame(1, (int) $modelo->versao);
        $this->assertCount(2, $this->model->getItens($idModelo), 'os itens antigos continuam');
    }

    // --- Registros do sistema antigo ----------------------------------------

    public function testRegistroAntigoSemSnapshotAbreReconstruidoENaoSome(): void
    {
        $idModelo = $this->modeloPronto();
        $itens = $this->model->getItens($idModelo);
        $this->db->insert('os_checklist', ['idOs' => 3, 'idChecklist' => $idModelo, 'dataPreenchimento' => '2025-01-10 10:00:00', 'preenchidoPor' => 5, 'etapa' => 'nao_informada', 'status' => 'concluido']);
        $id = (int) $this->db->insert_id();
        $this->db->insert('os_checklist_respostas', ['idOsChecklist' => $id, 'idItem' => (int) $itens[1]['idItem'], 'resposta' => 'SN123']);

        $snapshot = $this->model->snapshotDoPreenchimento($this->model->getPreenchimento($id));

        $this->assertNotNull($snapshot);
        $this->assertTrue(checklistEhReconstruido($snapshot));
        $this->assertSame(['Número de série'], array_column($snapshot['itens'], 'nome'), 'só a pergunta que tem resposta');
        $this->assertFalse($snapshot['itens'][0]['visivelCliente']);
        $this->assertNull($this->linhaDoChecklist($id)->snapshot, 'a leitura não grava nada');
    }

    public function testRascunhoSemSnapshotNaoEReconstruido(): void
    {
        $idModelo = $this->modeloPronto();
        $this->db->insert('os_checklist', ['idOs' => 3, 'idChecklist' => $idModelo, 'dataPreenchimento' => '2025-01-10 10:00:00', 'etapa' => 'entrada', 'status' => 'rascunho']);

        $this->assertNull($this->model->snapshotDoPreenchimento($this->model->getPreenchimento((int) $this->db->insert_id())));
    }

    public function testSnapshotGravadoTemPrioridadeSobreOModeloAtual(): void
    {
        [$id] = $this->checklistIniciado();
        $this->model->salvarPreenchimento($id, [], null, true, 'Ana');

        $this->model->salvarModelo((int) $this->linhaDoChecklist($id)->idChecklist, $this->dadosDoModelo('Outro'), checklistItensDoPost([['nome' => 'Novo', 'tipo' => 'texto']])['itens']);
        $snapshot = $this->model->snapshotDoPreenchimento($this->model->getPreenchimento($id));

        $this->assertFalse(checklistEhReconstruido($snapshot));
        $this->assertSame(['Tela', 'Número de série'], array_column($snapshot['itens'], 'nome'));
    }

    // --- Proteção do histórico na exclusão de OS ----------------------------

    public function testOsComChecklistConcluidoNaoPodeSerExcluida(): void
    {
        [$id, $itens] = $this->checklistIniciado(77);
        $this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('conforme')], null, true, 'Ana');

        $mensagem = $this->model->bloqueioDeExclusaoDeOs([77]);

        $this->assertNotNull($mensagem);
        $this->assertStringContainsString('#0077', $mensagem);
        $this->assertSame($mensagem, $this->model->removerRascunhosDasOs([77]), 'a remoção também recusa');
        $this->assertNotNull($this->model->getPreenchimento($id), 'nada foi apagado');
        $this->assertSame(1, $this->totalDeRespostas($id));
    }

    public function testBloqueioValeParaAlgumaDasOsDeUmCliente(): void
    {
        [$id, $itens] = $this->checklistIniciado(20);
        $this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('conforme')], null, true, 'Ana');

        $this->assertNull($this->model->bloqueioDeExclusaoDeOs([21, 22]));
        $this->assertNotNull($this->model->bloqueioDeExclusaoDeOs([21, 20, 22]));
        $this->assertNull($this->model->bloqueioDeExclusaoDeOs([]));
        $this->assertNull($this->model->bloqueioDeExclusaoDeOs([0, -3]));
    }

    public function testOsSoComRascunhosPodeSerExcluidaERascunhosSaemJunto(): void
    {
        [$id, $itens] = $this->checklistIniciado(88);
        $this->model->salvarPreenchimento($id, [$itens[0] => $this->resposta('conforme')], null, false, 'Ana');
        $this->model->adicionarFoto(['idOsChecklist' => $id, 'idItem' => null, 'anexo' => 'a.jpg', 'thumb' => '', 'path' => 'checklists/inexistente', 'enviadoPor' => 5, 'enviadoPorNome' => 'Ana']);

        $this->assertNull($this->model->bloqueioDeExclusaoDeOs([88]));
        $this->assertNull($this->model->removerRascunhosDasOs([88]));

        $this->assertNull($this->model->getPreenchimento($id));
        $this->assertSame(0, $this->totalDeRespostas($id));
        $this->assertSame(0, $this->db->count_all_results('os_checklist_anexos'));
    }

    public function testRascunhoDeOutraOsNaoEAfetado(): void
    {
        [$id] = $this->checklistIniciado(1);
        $this->model->iniciar(2, (int) $this->linhaDoChecklist($id)->idChecklist, 'entrada', 5, 'Ana');

        $this->assertNull($this->model->removerRascunhosDasOs([1]));

        $this->assertSame(1, $this->db->count_all_results('os_checklist'), 'só o da OS 2 sobrou');
    }

    // --- Arquivos das fotos -------------------------------------------------

    public function testExcluirOsApagaOsArquivosDasFotosDoRascunho(): void
    {
        $pasta = armazenamentoPasta('checklists/05-2026/OS-9/thumbs');
        $this->assertNotNull($pasta);
        $pastaDaFoto = dirname($pasta);
        file_put_contents($pastaDaFoto . DIRECTORY_SEPARATOR . 'foto.jpg', 'x');
        file_put_contents($pasta . DIRECTORY_SEPARATOR . 'thumb_foto.jpg', 'x');

        [$id] = $this->checklistIniciado(9);
        $this->model->adicionarFoto(['idOsChecklist' => $id, 'idItem' => null, 'anexo' => 'foto.jpg', 'thumb' => 'thumb_foto.jpg', 'path' => 'checklists/05-2026/OS-9', 'enviadoPor' => 5, 'enviadoPorNome' => 'Ana']);

        $this->assertNull($this->model->removerRascunhosDasOs([9]));

        $this->assertFileDoesNotExist($pastaDaFoto . DIRECTORY_SEPARATOR . 'foto.jpg');
        $this->assertFileDoesNotExist($pasta . DIRECTORY_SEPARATOR . 'thumb_foto.jpg');
    }

    public function testExcluirRascunhoDevolveAsFotosParaOControllerApagarOsArquivos(): void
    {
        $pasta = armazenamentoPasta('checklists/05-2026/OS-4/thumbs');
        $this->assertNotNull($pasta);
        $pastaDaFoto = dirname($pasta);
        file_put_contents($pastaDaFoto . DIRECTORY_SEPARATOR . 'foto.jpg', 'x');

        [$id] = $this->checklistIniciado(4);
        $this->model->adicionarFoto(['idOsChecklist' => $id, 'idItem' => null, 'anexo' => 'foto.jpg', 'thumb' => '', 'path' => 'checklists/05-2026/OS-4', 'enviadoPor' => 5, 'enviadoPorNome' => 'Ana']);

        $fotos = $this->model->excluirRascunho($id);
        $this->assertFileExists($pastaDaFoto . DIRECTORY_SEPARATOR . 'foto.jpg', 'o model só remove as linhas; o disco é do chamador');

        checklistApagarArquivosDasFotos($fotos);
        $this->assertFileDoesNotExist($pastaDaFoto . DIRECTORY_SEPARATOR . 'foto.jpg');
    }

    private function apagar(string $caminho): void
    {
        if (is_file($caminho) || is_link($caminho)) {
            unlink($caminho);

            return;
        }
        foreach (is_dir($caminho) ? scandir($caminho) : [] as $item) {
            if ($item !== '.' && $item !== '..') {
                $this->apagar($caminho . DIRECTORY_SEPARATOR . $item);
            }
        }
        if (is_dir($caminho)) {
            rmdir($caminho);
        }
    }

    // --- Garantias de código ------------------------------------------------

    public function testSalvarEExcluirRascunhoNaoUsamAffectedRows(): void
    {
        $fonte = (string) file_get_contents(APPPATH . 'models' . DIRECTORY_SEPARATOR . 'Checklists_model.php');

        foreach (['salvarPreenchimento', 'excluirRascunho'] as $metodo) {
            $inicio = strpos($fonte, 'public function ' . $metodo . '(');
            $this->assertNotFalse($inicio);
            $fim = strpos($fonte, "\n    }\n", $inicio);
            $corpo = substr($fonte, $inicio, $fim - $inicio);

            $this->assertStringNotContainsString('affected_rows', $corpo, "{$metodo} não pode depender de affected_rows()");
            $this->assertStringContainsString('transacao(', $corpo, "{$metodo} roda em transação");
        }
    }
}
