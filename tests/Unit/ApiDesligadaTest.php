<?php

/**
 * API desligada: com API_ENABLED falso nenhuma rota da API existe (nem a
 * documentação), e os controllers barram a chamada direta por
 * index.php/api_v2 e index.php/api_docs, que o roteamento padrão do CI
 * alcançaria sem as rotas de routes_api.php.
 */
final class ApiDesligadaTest extends MaposTestCase
{
    private mixed $anterior;

    protected function setUp(): void
    {
        parent::setUp();
        $this->anterior = $_ENV['API_ENABLED'] ?? null;
        require_once APPPATH . 'helpers/general_helper.php';
    }

    protected function tearDown(): void
    {
        if ($this->anterior === null) {
            unset($_ENV['API_ENABLED']);
        } else {
            $_ENV['API_ENABLED'] = $this->anterior;
        }
        parent::tearDown();
    }

    public function testApiHabilitadaSegueAFlag(): void
    {
        unset($_ENV['API_ENABLED']);
        $this->assertFalse(apiHabilitada());

        foreach (['false', '0', '', 'enter_api_enabled', 'nao'] as $valor) {
            $_ENV['API_ENABLED'] = $valor;
            $this->assertFalse(apiHabilitada(), "valor: {$valor}");
        }
        foreach (['true', '1', 'on', 'yes'] as $valor) {
            $_ENV['API_ENABLED'] = $valor;
            $this->assertTrue(apiHabilitada(), "valor: {$valor}");
        }
    }

    /** @return array<string, string> */
    private function rotas(): array
    {
        $route = [];
        include APPPATH . 'config/routes.php';

        return $route;
    }

    public function testDesligadaNaoRegistraNenhumaRotaDaApiNemADocumentacao(): void
    {
        $_ENV['API_ENABLED'] = 'false';
        $rotas = array_keys($this->rotas());

        $this->assertSame([], array_values(array_filter($rotas, static fn (string $rota): bool => str_starts_with($rota, 'api'))));
    }

    public function testLigadaRegistraAV2EADocumentacao(): void
    {
        $_ENV['API_ENABLED'] = 'true';
        $rotas = $this->rotas();

        $this->assertSame('api_v2/index', $rotas['api/v2/(.+)'] ?? null);
        $this->assertSame('api_docs/index', $rotas['api/docs'] ?? null);
        $this->assertArrayNotHasKey('api/v1/(.+)', $rotas, 'A v1 saiu na v6.');
    }

    /**
     * Os controllers da v1 podem ter ficado no servidor (o atualizador de uma
     * 5.x só sobrescreve arquivos) e o CI os acharia pela pasta: a rota
     * responde 404 antes disso.
     */
    public function testAV1RespondeSempre404MesmoComOsControllersAntigosNoServidor(): void
    {
        $_ENV['API_ENABLED'] = 'true';
        $rotas = $this->rotas();

        $this->assertSame('api_v2/removida', $rotas['api/v1(/.*)?'] ?? null);
        foreach (['api/v1', 'api/v1/clientes', 'api/v1/UsuariosController/login', 'api/v1/client/ClientOsController/index'] as $uri) {
            $this->assertSame(1, preg_match('#^api/v1(/.*)?$#', $uri), $uri);
        }
        foreach (['api/v10', 'api/v2/os', 'api/docs'] as $uri) {
            $this->assertSame(0, preg_match('#^api/v1(/.*)?$#', $uri), $uri);
        }

        $controller = (string) file_get_contents(APPPATH . 'controllers/Api_v2.php');
        $this->assertMatchesRegularExpression('/function removida\(\)\s*\{\s*show_404\(\);\s*\}/', $controller);
    }

    public function testControllersBarramAntesDeQualquerCoisa(): void
    {
        foreach (['Api_v2', 'Api_docs'] as $controller) {
            $fonte = (string) file_get_contents(APPPATH . "controllers/{$controller}.php");

            $this->assertMatchesRegularExpression('/function __construct\(\)\s*\{\s*parent::__construct\(\);\s*if \(! apiHabilitada\(\)\) \{\s*show_404\(\);\s*\}/s', $fonte, $controller);
        }
    }
}
