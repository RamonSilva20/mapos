<?php

require_once APPPATH . 'models/Os_status_model.php';
require_once APPPATH . 'controllers/Os_status.php';

// O url_helper não é carregado nos testes.
if (! function_exists('base_url')) {
    function base_url($uri = '')
    {
        return 'http://mapos.test/' . ltrim((string) $uri, '/');
    }
}

if (! function_exists('site_url')) {
    function site_url($uri = '')
    {
        return 'http://mapos.test/index.php/' . ltrim((string) $uri, '/');
    }
}

if (! function_exists('current_url')) {
    function current_url()
    {
        return 'http://mapos.test/index.php/os_status';
    }
}

if (! function_exists('redirect')) {
    /** No framework, redirect() encerra a requisição; aqui interrompe o controller. */
    function redirect($uri = '')
    {
        throw new OsStatusRedirecionou((string) $uri);
    }
}

final class OsStatusRedirecionou extends RuntimeException
{
    public function __construct(public readonly string $destino)
    {
        parent::__construct('redirect: ' . $destino);
    }
}

/**
 * Configurações > Status da OS: o controller de verdade sobre o SQLite, com o
 * layout, a sessão e a permissão trocados por dublês.
 */
final class OsStatusTelaTest extends MaposTestCase
{
    /** @var list<string> */
    public static array $auditoria = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$auditoria = [];
        OsStatusTabela::criar($this->db);
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, status_id INTEGER)');
        $this->db->query('CREATE TABLE os_historico (idHistorico INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER, status_anterior_id INTEGER, status_novo_id INTEGER, origem TEXT)');
    }

    protected function tearDown(): void
    {
        osStatusDefinir(null);
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $post  vazio = GET
     * @param  array<string, string>  $configuracao
     */
    private function controller(array $post = [], bool $permitido = true, array $configuracao = ['os_status_inicial' => '3', 'os_status_faturar' => '8'], ?int $idDaUrl = null): object
    {
        $controller = new class() extends Os_status {
            public $os_status_model;

            public $mapos_model;

            public $load;

            public $input;

            public $session;

            public $uri;

            public $permission;

            public ?array $tela = null;

            public function __construct()
            {
            }

            protected function auditar(string $tarefa): void
            {
                OsStatusTelaTest::$auditoria[] = $tarefa;
            }

            // A validação de campo vazio e tamanho é a mesma de osStatusValidar().
            protected function validarFormulario(string $regras): array
            {
                return [];
            }

            public function layout()
            {
                $this->tela = $this->data;

                return null;
            }
        };

        $model = new Os_status_model();
        $model->db = $this->db;
        $controller->os_status_model = $model;
        $controller->permission = new class($permitido) {
            public function __construct(private bool $permitido)
            {
            }

            public function checkPermission($grupo, $permissao)
            {
                return $this->permitido && $permissao === 'cSistema';
            }
        };
        $controller->data = ['configuration' => $configuracao];
        $controller->load = new class() {
            public function model($nome)
            {
            }
        };
        $controller->mapos_model = new class() {
            public array $salvo = [];

            public function saveConfiguracao($dados)
            {
                $this->salvo = $dados;

                return true;
            }
        };
        $controller->input = new class($post) {
            public function __construct(private array $post)
            {
            }

            public function method()
            {
                return $this->post === [] ? 'get' : 'post';
            }

            public function post($chave = null)
            {
                return $chave === null ? $this->post : ($this->post[$chave] ?? null);
            }
        };
        $controller->session = new class() {
            public array $flash = [];

            public function set_flashdata($chave, $valor)
            {
                $this->flash[$chave] = $valor;
            }

            public function userdata($chave)
            {
                return null;
            }
        };
        $controller->uri = new class($idDaUrl) {
            public function __construct(private ?int $id)
            {
            }

            public function segment($n)
            {
                return $n === 3 ? $this->id : null;
            }
        };

        return $controller;
    }

    /** Chama o método e devolve para onde redirecionou (null = renderizou a tela). */
    private function chamar(object $controller, string $metodo): ?string
    {
        try {
            $controller->{$metodo}();
        } catch (OsStatusRedirecionou $r) {
            return $r->destino;
        }

        return null;
    }

    private function linhaDoStatus(int $id): object
    {
        return $this->db->where('id', $id)->get('os_status')->row();
    }

    public function testSemPermissaoNadaMuda(): void
    {
        foreach (['gerenciar' => [], 'adicionar' => ['nome' => 'X', 'etapa' => 'aberta', 'cor' => 'info', 'ativo' => '1'], 'mover' => ['alvo' => '3:subir'], 'excluir' => ['id' => '2'], 'regras' => ['os_status_inicial' => '4', 'os_status_faturar' => '7']] as $metodo => $post) {
            $controller = $this->controller($post, false);

            $this->assertSame('http://mapos.test/', $this->chamar($controller, $metodo), $metodo);
            $this->assertArrayHasKey('error', $controller->session->flash);
            $this->assertSame([], $controller->mapos_model->salvo);
        }

        $this->assertSame(9, $this->db->count_all('os_status'));
        $this->assertSame('3', (string) $this->linhaDoStatus(3)->ordem, 'A ordem não mudou.');
        $this->assertSame([], self::$auditoria);
    }

    public function testListagemTrazAContagemDeOsEOsPapeis(): void
    {
        $this->db->insert_batch('os', [['status_id' => 3], ['status_id' => 3], ['status_id' => 8]]);
        $controller = $this->controller();

        $this->assertNull($this->chamar($controller, 'gerenciar'));

        $linhas = $controller->tela['results'];
        $this->assertSame(array_column(OS_STATUS_PADRAO, 'nome'), array_column($linhas, 'nome'));
        $this->assertSame(2, (int) $linhas[2]->total_os);
        $this->assertSame(['3' => ['OS nova'], '8' => ['Faturar']], array_map(null, array_combine(array_map('strval', array_keys($controller->tela['papeis'])), $controller->tela['papeis'])));
        $this->assertSame('Novo status', $controller->tela['topbar_acao']['label']);
    }

    public function testCadastraNoFimDaOrdemERegistraNaAuditoria(): void
    {
        $controller = $this->controller(['nome' => '  Aguardando cliente ', 'etapa' => 'aguardando', 'cor' => 'warning', 'listar' => '1', 'ativo' => '1']);

        $this->assertSame('os_status', $this->chamar($controller, 'adicionar'));

        $novo = $this->db->where('nome', 'Aguardando cliente')->get('os_status')->row();
        $this->assertNotNull($novo);
        $this->assertSame(['aguardando', 'warning', 10, 1, 1], [$novo->etapa, $novo->cor, (int) $novo->ordem, (int) $novo->listar, (int) $novo->ativo]);
        $this->assertSame(['Cadastrou status de OS ID 10: "Aguardando cliente" (Aguardando)'], self::$auditoria);
    }

    public function testNomeRepetidoEtapaECorInvalidasVoltamComErroPorCampo(): void
    {
        $controller = $this->controller(['nome' => 'aberto', 'etapa' => 'inventada', 'cor' => 'primary', 'ativo' => '1']);

        $this->assertNull($this->chamar($controller, 'adicionar'));

        $this->assertSame(['nome', 'etapa', 'cor'], array_keys($controller->tela['erros']));
        $this->assertSame('aberto', $controller->tela['valores']['nome'], 'O formulário volta com o que foi digitado.');
        $this->assertSame(9, $this->db->count_all('os_status'));
    }

    public function testEtapaDeStatusComOsNaoMudaMasONomeSim(): void
    {
        $this->db->insert('os', ['status_id' => 6]);

        $recusado = $this->controller(['nome' => 'Aguardando Peças', 'etapa' => 'aberta', 'cor' => 'warning', 'listar' => '1', 'ativo' => '1'], idDaUrl: 6);
        $this->assertNull($this->chamar($recusado, 'editar'));
        $this->assertStringContainsString('Uma OS está neste status', $recusado->tela['erros']['etapa']);
        $this->assertSame('aguardando', $this->linhaDoStatus(6)->etapa);

        // Com a etapa travada o select vem desabilitado e o navegador não a envia.
        $renomeado = $this->controller(['nome' => 'Aguardando peça', 'cor' => 'warning', 'listar' => '1', 'ativo' => '1'], idDaUrl: 6);
        $this->assertSame('os_status', $this->chamar($renomeado, 'editar'));
        $this->assertSame(['Aguardando peça', 'aguardando'], [$this->linhaDoStatus(6)->nome, $this->linhaDoStatus(6)->etapa]);
        $this->assertSame(['Renomeou o status de OS ID 6 para "Aguardando peça" (era "Aguardando Peças")'], self::$auditoria);
    }

    public function testNaoDesativaOStatusDeUmaOsNovaNemODoFaturar(): void
    {
        foreach ([3, 8] as $id) {
            $controller = $this->controller(['nome' => $this->linhaDoStatus($id)->nome, 'etapa' => $this->linhaDoStatus($id)->etapa, 'cor' => 'info', 'listar' => '1'], idDaUrl: $id);

            $this->assertNull($this->chamar($controller, 'editar'));
            $this->assertArrayHasKey('ativo', $controller->tela['erros']);
            $this->assertSame(1, (int) $this->linhaDoStatus($id)->ativo);
        }
    }

    public function testNaoDeixaAEtapaCanceladaSemStatusAtivo(): void
    {
        $controller = $this->controller(['nome' => 'Cancelado', 'etapa' => 'cancelada', 'cor' => 'danger', 'listar' => '1'], idDaUrl: 9);

        $this->assertNull($this->chamar($controller, 'editar'));
        $this->assertStringContainsString('único status ativo da etapa cancelada', $controller->tela['erros']['ativo']);
    }

    public function testExcluiSoStatusSemOsSemHistoricoEForaDasRegras(): void
    {
        $this->db->insert('os', ['status_id' => 2]);
        $this->db->insert('os_historico', ['os_id' => 1, 'status_anterior_id' => 4, 'status_novo_id' => 2, 'origem' => 'painel']);

        foreach ([2 => 'neste status', 4 => 'histórico', 3 => 'OS nova', 8 => 'Faturar'] as $id => $motivo) {
            $controller = $this->controller(['id' => (string) $id]);
            $this->assertSame('os_status', $this->chamar($controller, 'excluir'));
            $this->assertStringContainsString($motivo, $controller->session->flash['error'], (string) $id);
        }
        $this->assertSame(9, $this->db->count_all('os_status'));

        $controller = $this->controller(['id' => '5']);
        $this->assertSame('os_status', $this->chamar($controller, 'excluir'));
        $this->assertSame('Status excluído.', $controller->session->flash['success']);
        $this->assertSame(0, $this->db->where('id', 5)->count_all_results('os_status'));
        $this->assertSame(['Excluiu o status de OS ID 5: "Em Andamento"'], self::$auditoria);
    }

    public function testMoverTrocaComOVizinhoERenumera(): void
    {
        $this->assertSame('os_status', $this->chamar($this->controller(['alvo' => '3:subir']), 'mover'));
        $this->assertSame('os_status', $this->chamar($this->controller(['alvo' => '1:subir']), 'mover'), 'O primeiro não sobe.');

        $ordem = array_column($this->db->order_by('ordem')->get('os_status')->result(), 'nome');
        $this->assertSame(['Orçamento', 'Aberto', 'Negociação', 'Aprovado'], array_slice($ordem, 0, 4));
        $this->assertSame(range(1, 9), array_map('intval', array_column($this->db->order_by('ordem')->get('os_status')->result(), 'ordem')));
        $this->assertCount(1, self::$auditoria);
    }

    public function testRegrasRecusamEtapaInvalidaEGravamAsValidas(): void
    {
        $recusada = $this->controller(['os_status_inicial' => '9', 'os_status_faturar' => '1']);
        $this->assertNull($this->chamar($recusada, 'regras'));
        $this->assertSame(['os_status_inicial', 'os_status_faturar'], array_keys($recusada->tela['erros_regras']));
        $this->assertSame('9', $recusada->tela['inicial'], 'A tela volta com o que foi escolhido.');
        $this->assertSame([], $recusada->mapos_model->salvo);

        $this->db->where('id', 4)->update('os_status', ['ativo' => 0]);
        $inativo = $this->controller(['os_status_inicial' => '4', 'os_status_faturar' => '8']);
        $this->assertNull($this->chamar($inativo, 'regras'));
        $this->assertArrayHasKey('os_status_inicial', $inativo->tela['erros_regras']);

        $aceita = $this->controller(['os_status_inicial' => '1', 'os_status_faturar' => '7']);
        $this->assertSame('os_status', $this->chamar($aceita, 'regras'));
        $this->assertSame(['os_status_inicial' => 1, 'os_status_faturar' => 7], $aceita->mapos_model->salvo);
        $this->assertSame(['Alterou o status de uma OS nova para "Orçamento" (era "Aberto")', 'Alterou o status do Faturar para "Finalizado" (era "Faturado")'], self::$auditoria);
    }

    /** Exatamente 45 caracteres (o máximo do nome), com acentos: mais bytes que caracteres. */
    private function nome45(string $semente): string
    {
        $nome = mb_substr(str_repeat($semente, 45), 0, 45);
        $this->assertSame(45, mb_strlen($nome));
        $this->assertGreaterThan(45, strlen($nome));

        return $nome;
    }

    /** logs.tarefa é VARCHAR(100): o MySQL corta sem erro o que passar disso. */
    private function afirmarQueCabeNaColunaDaAuditoria(): string
    {
        $this->assertNotSame([], self::$auditoria, 'A ação não foi registrada.');
        foreach (self::$auditoria as $tarefa) {
            $this->assertLessThanOrEqual(100, mb_strlen($tarefa), 'Passa de 100 caracteres (' . mb_strlen($tarefa) . "): {$tarefa}");
        }

        return implode("\n", self::$auditoria);
    }

    /** Um status com o maior id possível (10 dígitos) e o nome mais longo possível, no fim da ordem. */
    private function statusDeIdMaiorEPiorNome(string $nome, string $etapa = 'em_andamento'): int
    {
        $this->db->insert('os_status', ['id' => 2147483000, 'nome' => $nome, 'etapa' => $etapa, 'cor' => 'progress', 'ordem' => 10, 'listar' => 1, 'ativo' => 1]);

        return 2147483000;
    }

    public function testAuditoriaDoCadastroCabeNaColunaNoPiorCaso(): void
    {
        $this->statusDeIdMaiorEPiorNome('Reserva do id');
        $nome = $this->nome45('Ação-Ü');

        $this->assertSame('os_status', $this->chamar($this->controller(['nome' => $nome, 'etapa' => 'em_andamento', 'cor' => 'warning', 'listar' => '1', 'ativo' => '1']), 'adicionar'));

        $registro = $this->afirmarQueCabeNaColunaDaAuditoria();
        $this->assertCount(1, self::$auditoria);
        $this->assertStringContainsString("\"{$nome}\"", $registro, 'O nome inteiro.');
        $this->assertStringContainsString('(Em andamento)', $registro, 'O rótulo da etapa, não a chave.');
        $this->assertStringContainsString('ID 2147483001', $registro);
        $this->assertStringNotContainsString('em_andamento', $registro);
    }

    public function testAuditoriaDaEdicaoDeTodosOsCamposCabeNaColunaESemPerderNada(): void
    {
        $antigo = $this->nome45('Öção-');
        $novo = $this->nome45('Ñãé-');
        $id = $this->statusDeIdMaiorEPiorNome($antigo);

        $controller = $this->controller(['nome' => $novo, 'etapa' => 'aguardando', 'cor' => 'azulescuro'], idDaUrl: $id);
        $this->assertSame('os_status', $this->chamar($controller, 'editar'));

        $linha = $this->linhaDoStatus($id);
        $this->assertSame([$novo, 'aguardando', 'azulescuro', 0, 0], [$linha->nome, $linha->etapa, $linha->cor, (int) $linha->listar, (int) $linha->ativo], 'Tudo foi gravado.');

        $registro = $this->afirmarQueCabeNaColunaDaAuditoria();
        $this->assertStringContainsString("para \"{$novo}\"", $registro, 'O nome novo inteiro.');
        $this->assertStringContainsString("\"{$antigo}\"", $registro, 'O nome antigo não se perde: vai em um registro à parte.');
        $this->assertStringContainsString('Em andamento → Aguardando', $registro, 'Etapa pelo rótulo.');
        $this->assertStringContainsString(OS_STATUS_CORES_ROTULOS['progress'] . ' → Azul-escuro', $registro, 'Cor pelo rótulo.');
        $this->assertStringContainsString("Listagem sem filtro do status de OS ID {$id}: sim → não", $registro, 'Listar em sim/não.');
        $this->assertStringContainsString("Desativou o status de OS ID {$id}", $registro);
        $this->assertDoesNotMatchRegularExpression('/em_andamento|→ [01]\b|: [01] →/', $registro, 'Sem chave crua nem 0/1.');
        $this->assertCount(6, self::$auditoria, 'Nome (2 registros, por causa do nome antigo), etapa, cor, listar e ativo.');
    }

    public function testAuditoriaDeEdicaoSemMudarONomeIdentificaOStatusSemPassarDoLimite(): void
    {
        $nome = $this->nome45('Çã-Éü');
        $id = $this->statusDeIdMaiorEPiorNome($nome);

        $controller = $this->controller(['nome' => $nome, 'etapa' => 'em_andamento', 'cor' => 'azulescuro', 'listar' => '1', 'ativo' => '1'], idDaUrl: $id);
        $this->assertSame('os_status', $this->chamar($controller, 'editar'));

        $registro = $this->afirmarQueCabeNaColunaDaAuditoria();
        $this->assertCount(1, self::$auditoria);
        $this->assertStringContainsString("Cor do status de OS ID {$id}: " . OS_STATUS_CORES_ROTULOS['progress'] . ' → Azul-escuro', $registro);
        $this->assertStringContainsString('…', $registro, 'O nome, que é só contexto, foi cortado com reticências.');
    }

    public function testEdicaoSemMudancaNaoRegistraNada(): void
    {
        $controller = $this->controller(['nome' => 'Aguardando Peças', 'etapa' => 'aguardando', 'cor' => 'warning', 'listar' => '1', 'ativo' => '1'], idDaUrl: 6);

        $this->assertSame('os_status', $this->chamar($controller, 'editar'));
        $this->assertSame([], self::$auditoria);
    }

    public function testAuditoriaDeAtivarEListarMostraAAcaoENaoZeroOuUm(): void
    {
        $this->db->where('id', 6)->update('os_status', ['listar' => 0, 'ativo' => 0]);

        $controller = $this->controller(['nome' => 'Aguardando Peças', 'etapa' => 'aguardando', 'cor' => 'warning', 'listar' => '1', 'ativo' => '1'], idDaUrl: 6);
        $this->assertSame('os_status', $this->chamar($controller, 'editar'));

        $registro = $this->afirmarQueCabeNaColunaDaAuditoria();
        $this->assertStringContainsString('Listagem sem filtro do status de OS ID 6: não → sim', $registro);
        $this->assertStringContainsString('Ativou o status de OS ID 6', $registro);
    }

    public function testAuditoriaDeMoverEExcluirCabeNaColunaNoPiorCaso(): void
    {
        $nome = $this->nome45('Ãç-Ñé');
        $id = $this->statusDeIdMaiorEPiorNome($nome);

        $this->assertSame('os_status', $this->chamar($this->controller(['alvo' => "{$id}:subir"]), 'mover'));
        $registro = $this->afirmarQueCabeNaColunaDaAuditoria();
        $this->assertStringContainsString("Moveu o status de OS ID {$id} para cima", $registro);
        $this->assertStringContainsString("\"{$nome}\"", $registro, 'O nome cabe inteiro ao lado do id.');

        self::$auditoria = [];
        $this->assertSame('os_status', $this->chamar($this->controller(['id' => (string) $id]), 'excluir'));
        $registro = $this->afirmarQueCabeNaColunaDaAuditoria();
        $this->assertCount(1, self::$auditoria);
        $this->assertStringContainsString("\"{$nome}\"", $registro, 'Excluído, só o nome identifica o status.');
        $this->assertStringContainsString("ID {$id}", $registro);
    }

    public function testAuditoriaDasRegrasCabeNaColunaComOsQuatroNomesNoLimite(): void
    {
        // Status de uma OS nova: 3 -> 1; Faturar: 8 -> 7. Os quatro com 45 caracteres.
        $nomes = [3 => $this->nome45('Àã-Ôê'), 1 => $this->nome45('Çõ-Úí'), 8 => $this->nome45('Éü-Ãç'), 7 => $this->nome45('Ñé-Óâ')];
        foreach ($nomes as $id => $nome) {
            $this->db->where('id', $id)->update('os_status', ['nome' => $nome]);
        }

        $this->assertSame('os_status', $this->chamar($this->controller(['os_status_inicial' => '1', 'os_status_faturar' => '7'], configuracao: ['os_status_inicial' => '3', 'os_status_faturar' => '8']), 'regras'));

        $registro = $this->afirmarQueCabeNaColunaDaAuditoria();
        foreach ($nomes as $nome) {
            $this->assertStringContainsString("\"{$nome}\"", $registro, 'Os nomes, novos e antigos, ficam inteiros em algum registro.');
        }
        $this->assertStringContainsString("para \"{$nomes[1]}\"", $registro);
        $this->assertStringContainsString("para \"{$nomes[7]}\"", $registro);
    }

    public function testTelasRenderizamEscapandoONome(): void
    {
        $this->db->where('id', 6)->update('os_status', ['nome' => '<b>Peças</b>']);
        $this->db->insert('os', ['status_id' => 6]);

        $lista = $this->controller();
        $this->chamar($lista, 'gerenciar');
        $html = $this->renderizar('os_status/os_status', $lista->tela);
        $this->assertStringContainsString('&lt;b&gt;Peças&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Peças</b>', $html);
        $this->assertStringContainsString('name="os_status_faturar"', $html);
        $this->assertStringContainsString('value="6:subir"', $html);

        $formulario = $this->controller(idDaUrl: 6);
        $this->chamar($formulario, 'editar');
        $html = $this->renderizar('os_status/formulario', $formulario->tela);
        $this->assertMatchesRegularExpression('/<select[^>]*name="etapa"[^>]*disabled/', $html, 'Etapa travada: há OS no status.');
        $this->assertStringContainsString('Uma OS está neste status', $html);
    }

    private function renderizar(string $view, array $dados): string
    {
        $contexto = new class() {
            public object $security;

            public function __construct()
            {
                $this->security = new class() {
                    public function get_csrf_token_name()
                    {
                        return 'csrf';
                    }

                    public function get_csrf_hash()
                    {
                        return 'hash';
                    }
                };
            }
        };

        return (function (string $__arquivo, array $__dados): string {
            extract($__dados, EXTR_SKIP);
            ob_start();
            include $__arquivo;

            return (string) ob_get_clean();
        })->call($contexto, APPPATH . 'views/' . $view . '.php', $dados);
    }
}
