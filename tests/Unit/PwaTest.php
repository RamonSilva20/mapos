<?php

// Os helpers de URL do CodeIgniter, que o harness não carrega (mesmos de
// LoginViewTest: instalação na raiz, com o index.php na URL).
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

require_once APPPATH . 'controllers' . DIRECTORY_SEPARATOR . 'Pwa.php';
require_once APPPATH . 'hooks' . DIRECTORY_SEPARATOR . 'compress.php';

/**
 * Aplicativo instalável (docs/pwa.md): manifest dos dois contextos, service
 * worker com o cabeçalho de escopo, tags do <head> e página offline.
 */
final class PwaTest extends MaposTestCase
{
    /** site_url() de uma instalação qualquer, para testar subpasta e rewrite. */
    private static function siteUrl(string $base, bool $comIndex): callable
    {
        return static fn (string $uri = '') => rtrim($base, '/') . '/' . ($comIndex ? 'index.php/' : '') . ltrim($uri, '/');
    }

    public function testEscopoEhARaizDaInstalacao(): void
    {
        $this->assertSame('/', pwaEscopo('http://mapos.test/'));
        $this->assertSame('/', pwaEscopo('http://mapos.test'));
        $this->assertSame('/mapos/', pwaEscopo('https://empresa.com.br/mapos/'));
        $this->assertSame('/sistemas/mapos/', pwaEscopo('https://empresa.com.br/sistemas/mapos'));
    }

    public function testManifestDoPainelNaRaizComIndexPhp(): void
    {
        $manifest = pwaManifest('painel', 'Oficina do Zé', self::siteUrl('http://mapos.test/', true), 'http://mapos.test/', ['theme_color' => '#1f1633']);

        $this->assertSame('Oficina do Zé', $manifest['name']);
        $this->assertSame('Oficina do Zé', $manifest['short_name']);
        $this->assertSame('/index.php/', $manifest['start_url']);
        $this->assertSame('/index.php/', $manifest['id']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('pt-BR', $manifest['lang']);
        $this->assertSame('#1f1633', $manifest['theme_color']);
    }

    public function testManifestNaSubpastaSemIndexPhp(): void
    {
        $manifest = pwaManifest('painel', 'Map-OS', self::siteUrl('https://empresa.com.br/mapos/', false), 'https://empresa.com.br/mapos/');

        $this->assertSame('/mapos/', $manifest['start_url']);
        $this->assertSame('/mapos/', $manifest['scope']);
        $this->assertSame('/mapos/assets/img/pwa/icone-192.png', $manifest['icons'][0]['src']);
    }

    public function testManifestDaAreaDoClienteEhOutroAplicativo(): void
    {
        $siteUrl = self::siteUrl('https://empresa.com.br/mapos/', true);
        $painel = pwaManifest('painel', 'Map-OS', $siteUrl, 'https://empresa.com.br/mapos/');
        $cliente = pwaManifest('cliente', 'Map-OS', $siteUrl, 'https://empresa.com.br/mapos/');

        $this->assertSame('Map-OS — Área do cliente', $cliente['name']);
        $this->assertSame('Área do cliente', $cliente['short_name']);
        $this->assertSame('/mapos/index.php/mine', $cliente['start_url']);
        $this->assertSame('/mapos/index.php/mine', $cliente['scope'], 'O app do cliente não abre as telas do painel.');
        $this->assertNotSame($painel['id'], $cliente['id'], 'Ids diferentes: os dois podem ser instalados no mesmo aparelho.');
    }

    public function testNomeVazioVoltaParaMapOs(): void
    {
        $manifest = pwaManifest('painel', '  ', self::siteUrl('http://mapos.test/', true), 'http://mapos.test/');

        $this->assertSame('Map-OS', $manifest['name']);
        $this->assertSame('Map-OS', $manifest['short_name']);
    }

    public function testContextoForaDaListaEhRecusado(): void
    {
        $this->assertFalse(pwaContextoValido('admin'));
        $this->assertFalse(pwaContextoValido('../painel'));
        $this->assertFalse(pwaContextoValido(null));

        $this->expectException(InvalidArgumentException::class);
        pwaManifest('admin', 'Map-OS', self::siteUrl('http://mapos.test/', true), 'http://mapos.test/');
    }

    public function testIconesDoManifestExistemEtemOsTamanhosDeclarados(): void
    {
        $manifest = pwaManifest('painel', 'Map-OS', self::siteUrl('http://mapos.test/', true), 'http://mapos.test/');
        $propositos = [];

        foreach ($manifest['icons'] as $icone) {
            $arquivo = MAPOS_ROOT . '/' . ltrim($icone['src'], '/');
            $this->assertFileExists($arquivo, 'Rode npm run build:pwa.');
            $propositos[] = $icone['purpose'];

            if ($icone['type'] === 'image/png') {
                [$largura, $altura] = getimagesize($arquivo);
                $this->assertSame($icone['sizes'], $largura . 'x' . $altura, $icone['src']);
            }
        }

        $this->assertContains('maskable', $propositos);
        $this->assertContains('192x192', array_column($manifest['icons'], 'sizes'), 'O Chrome exige 192 e 512.');
        $this->assertContains('512x512', array_column($manifest['icons'], 'sizes'));

        [$largura] = getimagesize(MAPOS_ROOT . '/assets/img/pwa/apple-touch-icon.png');
        $this->assertSame(180, $largura);
    }

    public function testCoresSaemDoArquivoGeradoEIgnoramValorInvalido(): void
    {
        $this->assertSame(['theme_color' => '#1f1633', 'background_color' => '#1f1633'], pwaCores(MAPOS_ROOT));

        $raiz = sys_get_temp_dir() . '/mapos-pwa-' . bin2hex(random_bytes(4));
        mkdir($raiz . '/' . PWA_PASTA, 0o777, true);
        file_put_contents($raiz . '/' . PWA_PASTA . 'cores.json', json_encode(['theme_color' => 'red;}</style>', 'background_color' => '#ABCDEF']));

        try {
            $this->assertSame(['background_color' => '#ABCDEF'], pwaCores($raiz));
            $this->assertSame([], pwaCores($raiz . '/nao-existe'));
        } finally {
            unlink($raiz . '/' . PWA_PASTA . 'cores.json');
            rmdir($raiz . '/assets/img/pwa');
            rmdir($raiz . '/assets/img');
            rmdir($raiz . '/assets');
            rmdir($raiz);
        }
    }

    public function testControllerEntregaOManifestComOTipoCerto(): void
    {
        $pwa = $this->controller('Oficina "Central" <b>');
        $pwa->manifest('cliente');

        $this->assertSame('application/manifest+json', $pwa->output->tipo);
        $this->assertContains('Cache-Control: no-cache', $pwa->output->cabecalhos);

        $manifest = json_decode($pwa->output->corpo, true);
        $this->assertSame('Oficina "Central" <b> — Área do cliente', $manifest['name'], 'JSON, não HTML: o valor vai como texto.');
        $this->assertSame('/index.php/mine', $manifest['start_url']);
    }

    public function testControllerSemNomeNasConfiguracoesUsaOPadrao(): void
    {
        $pwa = $this->controller(null);
        $pwa->manifest('painel');

        $this->assertSame('Map-OS', json_decode($pwa->output->corpo, true)['name']);
    }

    public function testServiceWorkerTemEscopoDaRaizEAConfiguracaoNaFrente(): void
    {
        $pwa = $this->controller('Map-OS');
        $pwa->sw();

        $this->assertSame('text/javascript', $pwa->output->tipo);
        $this->assertContains('Service-Worker-Allowed: /', $pwa->output->cabecalhos);
        $this->assertContains('Cache-Control: no-cache', $pwa->output->cabecalhos);
        $this->assertStringStartsWith('self.MAPOS_PWA = {', $pwa->output->corpo);
        $this->assertStringContainsString('"offline":"/index.php/pwa/offline"', $pwa->output->corpo);
        $this->assertStringContainsString("addEventListener('fetch'", $pwa->output->corpo);

        preg_match('/^self\.MAPOS_PWA = (.*);$/m', $pwa->output->corpo, $m);
        $config = json_decode($m[1], true);
        $this->assertContains('/index.php/pwa/offline', $config['precache']);
        $this->assertContains('/assets/dist/app.css', $config['precache']);
        foreach ($config['precache'] as $caminho) {
            $this->assertDoesNotMatchRegularExpression('#/(mapos|os|vendas|clientes|mine|financeiro)(/|$)#', $caminho, 'Nenhuma tela do sistema vai para o cache.');
        }
    }

    public function testCompressaoSoMexeEmHtml(): void
    {
        // O hook compress junta tudo numa linha: no service worker, o resto do
        // arquivo virava o comentário da primeira linha com //.
        $this->assertTrue(compressMinifica('text/html'));
        $this->assertTrue(compressMinifica(''));
        $this->assertFalse(compressMinifica('text/javascript'));
        $this->assertFalse(compressMinifica('application/manifest+json'));
        $this->assertFalse(compressMinifica('application/json'));
        $this->assertFalse(compressMinifica('application/pdf'));
    }

    public function testConfiguracaoDoServiceWorkerNaoFechaOScript(): void
    {
        $codigo = pwaServiceWorker('', ['versao' => "5.0'</script>", 'offline' => '/x', 'precache' => []]);

        $this->assertStringNotContainsString('</script>', $codigo);
        $this->assertStringNotContainsString("'", $codigo);
    }

    public function testCabecaDoPainelLigaManifestServiceWorkerEIconeDoIos(): void
    {
        $html = $this->renderizarCabeca('painel', 'Oficina <Zé>');

        $this->assertStringContainsString('<link rel="manifest" href="http://mapos.test/index.php/pwa/manifest/painel" data-module="pwa/registrar"', $html);
        $this->assertStringContainsString('data-sw="http://mapos.test/index.php/pwa/sw?v="', $html);
        $this->assertStringContainsString('data-escopo="/"', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#1f1633">', $html);
        $this->assertStringContainsString('<link rel="apple-touch-icon" href="http://mapos.test/assets/img/pwa/apple-touch-icon.png">', $html);
        $this->assertStringContainsString('<meta name="apple-mobile-web-app-title" content="Oficina &lt;Zé&gt;">', $html);
    }

    public function testCabecaComContextoInvalidoEhRecusada(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->renderizarCabeca('qualquer', 'Map-OS');
    }

    public function testLoginsLigamOAplicativoCertoEAPaginaOfflineNenhum(): void
    {
        $this->assertStringContainsString('pwa/manifest/painel', $this->renderizarView('mapos/login'));
        $this->assertStringContainsString('pwa/manifest/cliente', $this->renderizarView('conecte/login'));
        $this->assertStringContainsString('pwa/manifest/cliente', $this->renderizarView('conecte/resetar_senha'));

        $offline = $this->renderizarView('pwa/offline');
        $this->assertStringNotContainsString('rel="manifest"', $offline);
        $this->assertStringContainsString('Sem conexão', $offline);
        $this->assertMatchesRegularExpression('/<a[^>]*href=""[^>]*>.*Tentar de novo/s', $offline, 'Recarrega a própria página.');
        $this->assertSame(0, preg_match('/<script(?![^>]*\bsrc=)[^>]*>/', $offline), 'Nenhum <script> inline.');
    }

    public function testMenuDoUsuarioTemOBotaoDeInstalarEscondido(): void
    {
        $menu = (string) file_get_contents(APPPATH . 'views/tema/conteudo.php');

        $this->assertMatchesRegularExpression('/<button type="button" data-pwa-instalar class="hidden /', $menu);
    }

    private function controller(?string $nome): Pwa
    {
        $db = new class($nome) {
            private array $condicoes = [];

            public function __construct(private ?string $nome)
            {
            }

            public function table_exists($tabela)
            {
                return $tabela === 'configuracoes';
            }

            public function select($campos)
            {
                return $this;
            }

            public function where($campo, $valor)
            {
                $this->condicoes[$campo] = $valor;

                return $this;
            }

            public function limit($n)
            {
                return $this;
            }

            public function get($tabela)
            {
                return $this;
            }

            public function row()
            {
                return $this->nome !== null && ($this->condicoes['config'] ?? null) === 'app_name' ? (object) ['valor' => $this->nome] : null;
            }
        };

        $output = new class() {
            public string $tipo = '';
            public array $cabecalhos = [];
            public string $corpo = '';

            public function set_content_type($tipo, $charset = null)
            {
                $this->tipo = $tipo;

                return $this;
            }

            public function set_header($cabecalho)
            {
                $this->cabecalhos[] = $cabecalho;

                return $this;
            }

            public function set_output($corpo)
            {
                $this->corpo = $corpo;

                return $this;
            }
        };

        $pwa = new class() extends Pwa {
            public $db;
            public $output;
        };
        $pwa->db = $db;
        $pwa->output = $output;

        return $pwa;
    }

    private function renderizarCabeca(string $contexto, string $nome): string
    {
        $render = function (string $pwaContexto, string $pwaNomeSistema) {
            ob_start();
            try {
                include APPPATH . 'views/tema/pwa.php';
            } finally {
                $html = (string) ob_get_clean();
            }

            return $html;
        };

        return $render($contexto, $nome);
    }

    private function renderizarView(string $view): string
    {
        $contexto = new class() {
            public object $config;
            public object $security;

            public function __construct()
            {
                $this->config = new class() {
                    public function item($nome)
                    {
                        return ['app_name' => 'Map-OS'][$nome] ?? null;
                    }
                };
                $this->security = new class() {
                    public function get_csrf_token_name()
                    {
                        return 'MAPOS_CSRF_TOKEN';
                    }

                    public function get_csrf_hash()
                    {
                        return 'hash';
                    }
                };
            }
        };

        $render = function (string $__view) {
            $erro = null;
            $sucesso = null;
            $email = '';
            $erros = [];
            $token = '';
            ob_start();
            include APPPATH . 'views/' . $__view . '.php';

            return (string) ob_get_clean();
        };

        return Closure::bind($render, $contexto, $contexto::class)($view);
    }
}
