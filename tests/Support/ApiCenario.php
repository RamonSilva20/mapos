<?php

require_once __DIR__ . '/ApiTabelas.php';
require_once APPPATH . 'libraries/Limite_login.php';

use Libraries\Api\Api;
use Libraries\Api\Autenticacao\Sessoes;
use Libraries\Api\Autenticacao\Tokens;
use Libraries\Api\Configuracao;
use Libraries\Api\Http\Requisicao;
use Libraries\Api\Http\Resposta;
use Libraries\Api\Rotas;
use Libraries\Api\SessaoEmMemoria;

/**
 * A API v2 inteira (Rotas::roteador(), os módulos e os models reais) sobre o
 * SQLite dos testes, para executar as rotas como o app faz: requisição,
 * token, permissão, módulo, model, resposta.
 *
 * A "instância do CodeIgniter" é um objeto com db, session, config e um
 * carregador que instancia os models de verdade (sem o construtor, que só
 * carrega helpers já carregados aqui).
 */
#[AllowDynamicProperties]
final class ApiCenario
{
    public const CHAVE = 'chave-de-teste-com-mais-de-32-caracteres!!';

    public object $ci;

    /** @var array<string, string> */
    public array $configuracoes = ['control_editos' => '0', 'control_edit_vendas' => '0', 'control_estoque' => '1', 'control_baixa' => '0'];

    public function __construct(public readonly object $db)
    {
        foreach ([...Rotas::HELPERS, 'general', 'validation', 'conecte', 'cobrancas', 'escape', 'audit'] as $helper) {
            self::carregarHelper($helper);
        }

        ApiTabelas::criar($db);
        self::criarTabelasDoSistema($db);
        // Como no banco real, o grupo 1 é o Administrador (PERMISSAO_ADMIN)
        // e o usuário 1 o administrador principal (USUARIO_SUPER_ADMIN): o que
        // os testes criam nunca ganha os poderes deles por acaso.
        ApiTabelas::usuario($db, 'admin@x.com', ApiTabelas::grupo($db, 'Administrador', ['cUsuario', 'cPermissao']));

        $ci = new stdClass();
        $ci->db = $db;
        $ci->session = new SessaoEmMemoria();
        $ci->config = new class() {
            public function item($nome)
            {
                return $nome === 'payment_gateways' ? [] : null;
            }

            public function load($arquivo)
            {
                return true;
            }
        };
        $ci->permission = new class() {
            public function checkPermission($grupo, $permissao)
            {
                return true;
            }
        };
        $ci->limite_login = new Limite_login(['db' => $db, 'segredo' => 'segredo', 'auditar' => static function (): void {
        }]);
        $ci->load = new class($ci) {
            public function __construct(private object $ci)
            {
            }

            public function model($nome, $apelido = null)
            {
                $classe = ucfirst(basename((string) $nome));
                require_once APPPATH . "models/{$classe}.php";
                $modelo = (new ReflectionClass($classe))->newInstanceWithoutConstructor();
                $modelo->db = $this->ci->db;
                $this->ci->{$apelido ?? strtolower($classe)} = $modelo;
            }

            public function library($nome, $parametros = null, $apelido = null)
            {
                $classe = basename((string) $nome);
                $propriedade = $apelido ?? strtolower($classe);
                if (isset($this->ci->{$propriedade})) {
                    return;
                }
                if (is_file(APPPATH . "libraries/{$nome}.php")) {
                    require_once APPPATH . "libraries/{$nome}.php";
                }
                if ($classe === 'Api_sessoes') {
                    $this->ci->{$propriedade} = new class() {
                        public function __call($metodo, $args)
                        {
                            return 0;
                        }
                    };

                    return;
                }
                $this->ci->{$propriedade} = new class() {
                    public function __call($metodo, $args)
                    {
                        return true;
                    }
                };
            }

            public function helper($nomes)
            {
                foreach ((array) $nomes as $nome) {
                    ApiCenario::carregarHelper($nome);
                }
            }

            public function config($arquivo)
            {
                return true;
            }

            public function __call($metodo, $args)
            {
                return null;
            }
        };
        $this->ci = $ci;
        CI_Model::$instancia = $ci;

        foreach ($this->configuracoes as $chave => $valor) {
            $db->insert('configuracoes', ['config' => $chave, 'valor' => $valor]);
        }
    }

    /**
     * O audit_helper declara log_info() sem function_exists, e outros testes
     * definem a sua: só carrega quando ela ainda não existe.
     */
    public static function carregarHelper(string $nome): void
    {
        if ($nome === 'audit' && function_exists('log_info')) {
            return;
        }
        if (is_file(APPPATH . "helpers/{$nome}_helper.php")) {
            require_once APPPATH . "helpers/{$nome}_helper.php";
        }
    }

    public function configurar(string $chave, string $valor): void
    {
        $this->db->where('config', $chave)->delete('configuracoes');
        $this->db->insert('configuracoes', ['config' => $chave, 'valor' => $valor]);
    }

    public function api(): Api
    {
        $configuracao = new Configuracao(self::CHAVE, 'http://mapos.test', 900, 3600, 86400, [], 0, false, 'http://mapos.test/index.php/api/v2');

        return new Api($this->ci, Rotas::roteador(), $configuracao, static fn (): bool => false);
    }

    /** @param  array<string, mixed>|null  $corpo */
    public function chamar(string $metodo, string $caminho, ?string $token = null, ?array $corpo = null): Resposta
    {
        $cabecalhos = $token !== null ? ['authorization' => 'Bearer ' . $token] : [];
        $bruto = '';
        if ($corpo !== null) {
            $cabecalhos['content-type'] = 'application/json';
            $bruto = (string) json_encode($corpo);
        }
        [$caminho, $consulta] = array_pad(explode('?', $caminho, 2), 2, '');
        parse_str($consulta, $parametros);

        // Cada chamada é uma requisição nova: o contexto (titular, sessão em
        // memória) não passa de uma para a outra.
        $this->ci->session = new SessaoEmMemoria();

        return $this->api()->atender(new Requisicao($metodo, $caminho, $parametros, $cabecalhos, $bruto, [], [], '10.0.0.1'));
    }

    public function token(string $tipo, int $id): string
    {
        $sessao = (new Sessoes($this->db, 3600, 86400))->criar($tipo, $id, null, null);

        return (new Tokens(self::CHAVE, 'http://mapos.test', 900))->emitirAcesso($tipo, $id, $sessao['sessao'])['token'];
    }

    /** @param  list<string>  $permissoes */
    public function tokenDeUsuario(array $permissoes, string $email = 'u@x.com'): string
    {
        return $this->token('usuario', ApiTabelas::usuario($this->db, $email, ApiTabelas::grupo($this->db, 'Grupo ' . $email, $permissoes)));
    }

    public function cliente(string $nome, string $email): int
    {
        $this->db->insert('clientes', ['nomeCliente' => $nome, 'email' => $email, 'senha' => password_hash('senha-certa-123', PASSWORD_BCRYPT, ['cost' => 4]), 'dataCadastro' => '2026-01-01']);

        return (int) $this->db->insert_id();
    }

    private static function criarTabelasDoSistema(object $db): void
    {
        foreach ([
            'CREATE TABLE configuracoes (idConfig INTEGER PRIMARY KEY AUTOINCREMENT, config VARCHAR(20) NOT NULL UNIQUE, valor TEXT NULL)',
            'CREATE TABLE garantias (idGarantias INTEGER PRIMARY KEY AUTOINCREMENT, dataGarantia TEXT, refGarantia TEXT, textoGarantia TEXT, usuarios_id INTEGER)',
            'CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER, usuarios_id INTEGER, garantias_id INTEGER, status_id INTEGER, faturado INTEGER DEFAULT 0,
                desconto REAL DEFAULT 0, valor_desconto REAL DEFAULT 0, tipo_desconto TEXT, valorTotal REAL, lancamento INTEGER, dataInicial TEXT, dataFinal TEXT, garantia TEXT,
                descricaoProduto TEXT, defeito TEXT, observacoes TEXT, laudoTecnico TEXT)',
            'CREATE TABLE produtos (idProdutos INTEGER PRIMARY KEY AUTOINCREMENT, codDeBarra TEXT, descricao TEXT, unidade TEXT, precoCompra REAL, precoVenda REAL, estoque INTEGER, estoqueMinimo INTEGER,
                saida INTEGER DEFAULT 1, entrada INTEGER DEFAULT 1)',
            'CREATE TABLE servicos (idServicos INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT, descricao TEXT, preco REAL)',
            'CREATE TABLE produtos_os (idProdutos_os INTEGER PRIMARY KEY AUTOINCREMENT, quantidade INTEGER, descricao TEXT, preco REAL, os_id INTEGER, produtos_id INTEGER, subTotal REAL,
                desconto REAL DEFAULT 0, tipo_desconto TEXT)',
            'CREATE TABLE servicos_os (idServicos_os INTEGER PRIMARY KEY AUTOINCREMENT, servico TEXT, quantidade REAL, preco REAL, os_id INTEGER, servicos_id INTEGER, subTotal REAL,
                desconto REAL DEFAULT 0, tipo_desconto TEXT)',
            'CREATE TABLE anotacoes_os (idAnotacoes INTEGER PRIMARY KEY AUTOINCREMENT, anotacao TEXT, data_hora TEXT, os_id INTEGER)',
            'CREATE TABLE anexos (idAnexos INTEGER PRIMARY KEY AUTOINCREMENT, anexo TEXT, thumb TEXT, url TEXT, path TEXT, os_id INTEGER)',
            'CREATE TABLE os_historico (idHistorico INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER, status_anterior_id INTEGER, status_novo_id INTEGER, usuarios_id INTEGER, data_hora TEXT, origem TEXT)',
            'CREATE TABLE vendas (idVendas INTEGER PRIMARY KEY AUTOINCREMENT, dataVenda TEXT, valorTotal REAL, desconto REAL DEFAULT 0, faturado INTEGER DEFAULT 0, clientes_id INTEGER,
                usuarios_id INTEGER, lancamentos_id INTEGER, observacoes TEXT, observacoes_cliente TEXT, valor_desconto REAL DEFAULT 0, tipo_desconto TEXT, garantia TEXT, status TEXT)',
            'CREATE TABLE itens_de_vendas (idItens INTEGER PRIMARY KEY AUTOINCREMENT, subTotal REAL, quantidade INTEGER, preco REAL, vendas_id INTEGER, produtos_id INTEGER,
                desconto REAL DEFAULT 0, tipo_desconto TEXT)',
            'CREATE TABLE lancamentos (idLancamentos INTEGER PRIMARY KEY AUTOINCREMENT, descricao TEXT, valor REAL, tipo_desconto TEXT, desconto REAL, valor_desconto REAL,
                clientes_id INTEGER, cliente_fornecedor TEXT, data_vencimento TEXT, data_pagamento TEXT, baixado INTEGER, forma_pgto TEXT, tipo TEXT, observacoes TEXT,
                usuarios_id INTEGER, vendas_id INTEGER, os_id INTEGER, categorias_id INTEGER, contas_id INTEGER, anexo TEXT)',
            'CREATE TABLE cobrancas (idCobranca INTEGER PRIMARY KEY AUTOINCREMENT, charge_id TEXT, status TEXT, os_id INTEGER, vendas_id INTEGER, clientes_id INTEGER, total INTEGER,
                expire_at TEXT, created_at TEXT, payment_gateway TEXT, payment_method TEXT, payment_url TEXT, link TEXT, pdf TEXT, barcode TEXT, message TEXT, request_delivery_address TEXT)',
            'CREATE TABLE emitente (id INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT, cnpj TEXT, ie TEXT, cep TEXT, rua TEXT, numero TEXT, bairro TEXT, cidade TEXT, uf TEXT,
                telefone TEXT, email TEXT, url_logo TEXT, complemento TEXT)',
            'CREATE TABLE login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, escopo VARCHAR(20) NOT NULL, tipo VARCHAR(10) NOT NULL, chave CHAR(64) NOT NULL,
                falhas INTEGER NOT NULL DEFAULT 0, bloqueado_ate DATETIME NULL, ultima_falha DATETIME NOT NULL)',
            'CREATE UNIQUE INDEX login_attempts_chave ON login_attempts (escopo, tipo, chave)',
            'CREATE TABLE email_queue (id INTEGER PRIMARY KEY AUTOINCREMENT, "to" TEXT, cc TEXT, bcc TEXT, message TEXT, status TEXT, date TEXT, headers TEXT)',
        ] as $sql) {
            $db->query($sql);
        }
        OsStatusTabela::criar($db);
    }

    public function encerrar(): void
    {
        CI_Model::$instancia = null;
    }
}
