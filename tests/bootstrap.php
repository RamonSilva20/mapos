<?php

/**
 * Bootstrap da suíte de testes.
 *
 * Sobe o mínimo do CodeIgniter 3 necessário para exercitar classes de
 * application/ sem servidor web e sem banco externo: as constantes de path,
 * o Query Builder e o SQLite em memória.
 */

define('MAPOS_ROOT', dirname(__DIR__));
define('APPPATH', MAPOS_ROOT . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR);
defined('FCPATH') || define('FCPATH', MAPOS_ROOT . DIRECTORY_SEPARATOR);
define('BASEPATH', MAPOS_ROOT . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'codeigniter' . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR);

require MAPOS_ROOT . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

// O Query Builder chama log_message() e show_error(); sob teste eles não têm
// para onde escrever, então viram stubs antes de o CI carregá-los.
if (! function_exists('log_message')) {
    function log_message($level, $message, $php_error = false)
    {
    }
}

if (! function_exists('show_error')) {
    function show_error($message, $status_code = 500, $heading = 'Erro')
    {
        throw new RuntimeException($heading . ': ' . $message);
    }
}

// html_escape() lê o charset por config_item(), que na versão do CI carrega o
// application/config/config.php inteiro e depende do .env. Sob teste basta o
// que as funções testadas consultam.
if (! function_exists('config_item')) {
    function config_item($item)
    {
        $config = ['charset' => 'UTF-8'];

        return $config[$item] ?? null;
    }
}

require BASEPATH . 'core' . DIRECTORY_SEPARATOR . 'Common.php';
require BASEPATH . 'database' . DIRECTORY_SEPARATOR . 'DB.php';

/**
 * Abre uma conexão nova do Query Builder em um SQLite em memória.
 *
 * O escopo é o mesmo do produção, com uma diferença: a produção roda MySQL e os
 * testes rodam SQLite. Isso muda detalhes de escape, então os testes verificam
 * que o payload sai como literal escapado e não como SQL executável, e não que
 * a string final seja idêntica byte a byte à do MySQL.
 */
function maposTestDatabase()
{
    $db = &DB([
        'dsn' => '',
        'hostname' => '',
        'username' => '',
        'password' => '',
        'database' => ':memory:',
        'dbdriver' => 'sqlite3',
        'dbprefix' => '',
        'pconnect' => false,
        'db_debug' => true,
        'cache_on' => false,
        'cachedir' => '',
        'char_set' => '',
        'dbcollat' => '',
        'swap_pre' => '',
        'encrypt' => false,
        'compress' => false,
        'stricton' => false,
        'failover' => [],
        'port' => '',
    ]);

    return $db;
}

// CI_Controller real exige a instância do framework. Os controllers testados
// não são instanciados, só funções puras chamadas via reflexão, então um stub
// vazio basta para que o arquivo do controller possa ser carregado.
if (! class_exists('CI_Controller', false)) {
    class CI_Controller
    {
    }
}

// Os models usam $this->db, que o CI_Model real busca na instância do
// framework. O stub expõe $db para o teste injetar o SQLite. Como o real, o
// resto ($this->load, $this->session, outro model) vem da instância do
// framework: aqui, a que o teste puser em CI_Model::$instancia (ApiCenario).
if (! class_exists('CI_Model', false)) {
    class CI_Model
    {
        /** @var object */
        public $db;

        public static ?object $instancia = null;

        public function __construct()
        {
        }

        public function __get($chave)
        {
            return self::$instancia?->{$chave};
        }
    }
}

// Mesma ideia para as migrations: o CI_Migration real busca o banco na
// instância do framework. O stub expõe $db para o teste injetar o SQLite.
if (! class_exists('CI_Migration', false)) {
    class CI_Migration
    {
        /** @var object */
        public $db;
    }
}

require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'general_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'armazenamento_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'financeiro_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'escape_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'tema_helper.php';
require_once MAPOS_ROOT . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'check-escape.php';
require_once MAPOS_ROOT . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'check-status-literal.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'js_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'componente_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'listagem_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'clientes_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'status_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'produtos_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'os_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'vendas_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'painel_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'configuracoes_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'pwa_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'os_status_helper.php';
require_once MAPOS_ROOT . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'OsStatusTabela.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'usuarios_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'icone_helper.php';
require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'layout_helper.php';
require_once MAPOS_ROOT . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'check-inline-script.php';
require_once APPPATH . 'libraries' . DIRECTORY_SEPARATOR . 'Permission.php';
require_once APPPATH . 'controllers' . DIRECTORY_SEPARATOR . 'Login.php';
require_once APPPATH . 'core' . DIRECTORY_SEPARATOR . 'MY_Controller.php';

require_once __DIR__ . DIRECTORY_SEPARATOR . 'MaposTestCase.php';