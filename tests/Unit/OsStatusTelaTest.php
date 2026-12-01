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
        $this->assertStringContainsString('Cadastrou o status de OS "Aguardando cliente"', self::$auditoria[0]);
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
        $this->assertStringContainsString('nome: Aguardando Peças → Aguardando peça', self::$auditoria[0]);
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
        $this->assertSame(['Excluiu o status de OS "Em Andamento" (ID 5).'], self::$auditoria);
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
        $this->assertSame(['Alterou o status de uma OS nova: "Aberto" → "Orçamento".', 'Alterou o status do Faturar: "Faturado" → "Finalizado".'], self::$auditoria);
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
