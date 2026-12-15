<?php

require_once APPPATH . 'helpers/manutencao_helper.php';
require_once APPPATH . 'controllers/Mine.php';

/**
 * Área do cliente com o banco desatualizado: depois de trocar os arquivos por
 * uma versão nova e antes do "Atualizar banco", as telas do cliente leem
 * tabelas e colunas que ainda não existem. O Mine precisa responder 503 com a
 * tela de manutenção, sem tocar nelas, como o painel faz em MY_Controller.
 */
final class AreaDoClienteManutencaoTest extends MaposTestCase
{
    private function ultimaMigration(): string
    {
        $arquivos = glob(APPPATH . 'database/migrations/*_*.php') ?: [];
        sort($arquivos, SORT_STRING);

        return substr(basename((string) end($arquivos)), 0, 14);
    }

    private function bancoNaVersao(string $versao): void
    {
        $this->db->query('CREATE TABLE migrations (version TEXT)');
        $this->db->query('INSERT INTO migrations (version) VALUES (?)', [$versao]);
    }

    private function controller(bool $ajax = false): AreaDoClienteTestavel
    {
        $c = $this->makeInstance(AreaDoClienteTestavel::class);
        $c->db = $this->db;
        $c->input = new class($ajax) {
            public function __construct(private bool $ajax)
            {
            }

            public function is_ajax_request()
            {
                return $this->ajax;
            }
        };
        $c->load = new class() {
            public string $html = '';

            /** @var list<string> */
            public array $carregados = [];

            public function helper($nome)
            {
            }

            public function model($nome)
            {
                $this->carregados[] = $nome;
            }

            public function view($arquivo, array $dados = [])
            {
                $render = static function (array $__dados, string $__view) {
                    extract($__dados);
                    ob_start();
                    include APPPATH . 'views/' . $__view . '.php';

                    return ob_get_clean();
                };
                $this->html = $render($dados, $arquivo);
            }
        };
        $c->output = new class($c->load) {
            public ?int $status = null;

            /** @var list<string> */
            public array $cabecalhos = [];

            public string $corpo = '';

            public function __construct(private object $load)
            {
            }

            public function set_status_header($status)
            {
                $this->status = $status;

                return $this;
            }

            public function set_header($cabecalho)
            {
                $this->cabecalhos[] = $cabecalho;

                return $this;
            }

            public function set_content_type($tipo, $charset = null)
            {
                return $this;
            }

            public function set_output($corpo)
            {
                $this->corpo = $corpo;

                return $this;
            }

            public function _display()
            {
                $this->corpo = $this->corpo !== '' ? $this->corpo : $this->load->html;
            }
        };

        return $c;
    }

    private function passou(AreaDoClienteTestavel $c): bool
    {
        try {
            $this->invokeMethod($c, 'exigirBancoAtualizado');
        } catch (AreaDoClienteInterrompida) {
            return false;
        }

        return true;
    }

    public function testComMigrationPendenteResponde503ComATelaDeManutencao(): void
    {
        $this->bancoNaVersao('20240503170400');
        $c = $this->controller();

        $this->assertFalse($this->passou($c));

        $this->assertSame(503, $c->output->status);
        $this->assertContains('Retry-After: 300', $c->output->cabecalhos);
        $this->assertStringContainsString('Sistema em atualização', $c->output->corpo);
        $this->assertStringNotContainsString('<script>', $c->output->corpo, 'Sem script inline.');
        $this->assertStringNotContainsString('<form', $c->output->corpo, 'O cliente não tem o que fazer aqui.');
        $this->assertSame([], $c->load->carregados, 'O Conecte_model (que lê as tabelas novas) nem é carregado.');
    }

    public function testBancoSemTabelaDeMigrationsTambemBloqueia(): void
    {
        $c = $this->controller();

        $this->assertFalse($this->passou($c));
        $this->assertSame(503, $c->output->status);
    }

    public function testAjaxRecebe503Json(): void
    {
        $this->bancoNaVersao('20240503170400');
        $c = $this->controller(true);

        $this->assertFalse($this->passou($c));

        $this->assertSame(503, $c->output->status);
        $dados = json_decode($c->output->corpo, true);
        $this->assertFalse($dados['result']);
        $this->assertNotSame('', $dados['message']);
    }

    public function testComOBancoEmDiaAAreaDoClienteSegueNormal(): void
    {
        $this->bancoNaVersao($this->ultimaMigration());
        $c = $this->controller();

        $this->assertTrue($this->passou($c));

        $this->assertNull($c->output->status);
        $this->assertSame('', $c->output->corpo);
    }

    public function testOConstrutorChamaOPortaoAntesDeCarregarOModel(): void
    {
        $fonte = (string) file_get_contents(APPPATH . 'controllers/Mine.php');

        $this->assertMatchesRegularExpression('/function __construct\(\)\s*\{\s*parent::__construct\(\);\s*\$this->exigirBancoAtualizado\(\);\s*\$this->load->model\(\'Conecte_model\'\);/s', $fonte);
    }
}

final class AreaDoClienteInterrompida extends RuntimeException
{
}

/** Mine sem o construtor, com o encerramento trocado por exceção. */
final class AreaDoClienteTestavel extends Mine
{
    public $db;

    public $input;

    public $load;

    public $output;

    protected function encerrar()
    {
        throw new AreaDoClienteInterrompida('exit');
    }
}
