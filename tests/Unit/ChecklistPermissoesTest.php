<?php

/**
 * Permissões do módulo de checklists. Complementa o PermissionsMapTest (que
 * confere o mapa de todos os controllers) com as regras específicas daqui:
 * cada método que mexe em dados de uma OS exige também vOs, e a exclusão de
 * OS e de cliente respeita o histórico de checklists.
 *
 * Lê o mapa e o código-fonte; não instancia o controller.
 */
final class ChecklistPermissoesTest extends MaposTestCase
{
    /** O que cada método público do controller exige (o corpo e o mapa têm de bater com isto). */
    private const ESPERADO = [
        'index' => ['cChecklist'],
        'modelos' => ['cChecklist'],
        'adicionarModelo' => ['cChecklist'],
        'editarModelo' => ['cChecklist'],
        'excluirModelo' => ['cChecklist'],
        'categorias' => ['cChecklist'],
        'alternarCategoria' => ['cChecklist'],
        'daOs' => ['vChecklist', 'vOs'],
        'iniciar' => ['aChecklist', 'vOs'],
        'preencher' => ['eChecklist', 'vOs'],
        'visualizar' => ['vChecklist', 'vOs'],
        'imprimir' => ['vChecklist', 'vOs'],
        'pdf' => ['vChecklist', 'vOs'],
        'foto' => ['vChecklist', 'vOs'],
        'enviarFoto' => ['eChecklist', 'vOs'],
        'excluirFoto' => ['eChecklist', 'vOs'],
        'excluir' => ['dChecklist', 'vOs'],
    ];

    /** Métodos que leem ou alteram dados de uma OS ou de um checklist dela. */
    private const TOCAM_DADOS_DE_OS = ['daOs', 'iniciar', 'preencher', 'visualizar', 'imprimir', 'pdf', 'foto', 'enviarFoto', 'excluirFoto', 'excluir'];

    private static function fonte(string $relativo): string
    {
        return (string) file_get_contents(APPPATH . str_replace('/', DIRECTORY_SEPARATOR, $relativo));
    }

    /** @return array<string, list<string>> */
    private static function mapa(): array
    {
        $config = [];
        include APPPATH . 'config' . DIRECTORY_SEPARATOR . 'permissions_map.php';

        $bloco = [];
        foreach ($config['permissions_map']['Checklists'] ?? [] as $metodo => $regra) {
            $codigos = is_array($regra) ? ($regra['todas'] ?? $regra['qualquer'] ?? []) : [$regra];
            $bloco[strtolower($metodo)] = $codigos;
        }

        return $bloco;
    }

    /** @return array<string, string> corpo de cada método público do controller */
    private static function corposDoControlador(): array
    {
        $fonte = self::fonte('controllers/Checklists.php');
        preg_match_all('/\n    public function (\w+)\(/', $fonte, $metodos, PREG_OFFSET_CAPTURE);

        $corpos = [];
        foreach ($metodos[1] as $indice => [$nome, $posicao]) {
            $fim = $metodos[0][$indice + 1][1] ?? strlen($fonte);
            $corpos[$nome] = substr($fonte, (int) $posicao, $fim - (int) $posicao);
        }

        return $corpos;
    }

    public function testTodoMetodoPublicoTemRegraEsperadaNoMapaENoCorpo(): void
    {
        $mapa = self::mapa();
        $corpos = self::corposDoControlador();
        unset($corpos['__construct']);

        $this->assertEqualsCanonicalizing(array_keys(self::ESPERADO), array_keys($corpos), 'método público novo precisa entrar na tabela deste teste');

        foreach (self::ESPERADO as $metodo => $esperado) {
            $noMapa = $mapa[strtolower($metodo)] ?? null;
            $this->assertNotNull($noMapa, "{$metodo} não está no permissions_map.php");
            $this->assertEqualsCanonicalizing($esperado, $noMapa, "mapa de {$metodo}");

            if ($metodo === 'index') {
                continue; // delega para modelos(), que faz a checagem
            }
            preg_match_all("/checkPermission\(\\\$this->session->userdata\('permissao'\), '(\w+)'\)/", $corpos[$metodo], $achadas);
            $this->assertEqualsCanonicalizing($esperado, $achadas[1], "checagens no corpo de {$metodo}()");
        }
    }

    public function testExcluirChecklistExigeDChecklistEVOs(): void
    {
        $this->assertEqualsCanonicalizing(['dChecklist', 'vOs'], self::mapa()['excluir']);

        $corpo = self::corposDoControlador()['excluir'];
        $this->assertStringContainsString("'dChecklist'", $corpo);
        $this->assertStringContainsString("'vOs'", $corpo);
        // A checagem de vOs vem antes de qualquer leitura ou exclusão.
        $this->assertLessThan(strpos($corpo, 'getPreenchimento'), strpos($corpo, "'vOs'"));
        $this->assertLessThan(strpos($corpo, 'excluirRascunho'), strpos($corpo, "'vOs'"));
    }

    public function testTodoMetodoQueTocaDadosDeOsExigeVOs(): void
    {
        $mapa = self::mapa();
        $corpos = self::corposDoControlador();

        foreach (self::TOCAM_DADOS_DE_OS as $metodo) {
            $this->assertContains('vOs', $mapa[strtolower($metodo)], "{$metodo} no mapa");
            $this->assertStringContainsString("'vOs'", $corpos[$metodo], "{$metodo} no corpo");
        }
    }

    public function testMetodosDeModelosNaoPedemVOsEPedemCChecklist(): void
    {
        foreach (['modelos', 'adicionarModelo', 'editarModelo', 'excluirModelo', 'categorias', 'alternarCategoria'] as $metodo) {
            $this->assertSame(['cChecklist'], self::mapa()[strtolower($metodo)], $metodo);
        }
    }

    public function testNaoHaAcessoADadosDeOsAntesDaChecagemDePermissao(): void
    {
        // Em cada método, nenhuma chamada ao model/OS vem antes das checagens.
        foreach (self::corposDoControlador() as $metodo => $corpo) {
            if (in_array($metodo, ['__construct', 'index'], true)) {
                continue;
            }
            $ultimaChecagem = strrpos($corpo, "checkPermission(\$this->session->userdata('permissao')");
            $primeiroAcesso = min(array_filter([
                strpos($corpo, '$this->checklists_model->'),
                strpos($corpo, '$this->os_model'),
                strpos($corpo, '$this->osDaUrl('),
                strpos($corpo, '$this->preenchimentoDaUrl('),
                strpos($corpo, '$this->dadosDoDocumento('),
            ], static fn ($posicao) => $posicao !== false) ?: [PHP_INT_MAX]);

            $this->assertNotFalse($ultimaChecagem, "{$metodo} não checa permissão");
            $this->assertLessThan($primeiroAcesso, $ultimaChecagem, "{$metodo} acessa dados antes de terminar de checar as permissões");
        }
    }

    // --- Proteção do histórico nos três caminhos que apagam OS --------------

    public function testExcluirOsPelaTelaChecaOsChecklistsAntesDeMexerEmCobrancaEEstoque(): void
    {
        $fonte = self::fonte('controllers/Os.php');
        $inicio = strpos($fonte, 'public function excluir()');
        $corpo = substr($fonte, $inicio, strpos($fonte, "\n    public function ", $inicio + 10) - $inicio);

        $bloqueio = strpos($corpo, 'bloqueioDeExclusaoDeOs');
        $remocao = strpos($corpo, 'removerRascunhosDasOs');
        $this->assertNotFalse($bloqueio);
        $this->assertNotFalse($remocao);
        $this->assertLessThan(strpos($corpo, "delete('cobrancas'"), $bloqueio, 'o bloqueio vem antes de apagar a cobrança');
        $this->assertLessThan(strpos($corpo, 'devolucaoEstoque('), $remocao, 'os rascunhos saem antes de a OS ser apagada');
        $this->assertLessThan(strpos($corpo, "delete('os'"), $remocao);
    }

    public function testExcluirOsPelaApiChecaOsChecklists(): void
    {
        $fonte = self::fonte('controllers/api/v1/OsController.php');

        $this->assertStringContainsString('bloqueioDeExclusaoDeOs', $fonte);
        $this->assertStringContainsString('removerRascunhosDasOs', $fonte);
        $this->assertLessThan(strpos($fonte, "delete('cobrancas'"), strpos($fonte, 'bloqueioDeExclusaoDeOs'));
    }

    public function testExcluirClienteChecaOsChecklistsDasOsDele(): void
    {
        $fonte = self::fonte('controllers/Clientes.php');

        $this->assertStringContainsString('bloqueioDeExclusaoDeOs', $fonte);
        $this->assertLessThan(strpos($fonte, 'removeClientOs('), strpos($fonte, 'bloqueioDeExclusaoDeOs'), 'o bloqueio vem antes de apagar as OS do cliente');
    }

    public function testAbaDeChecklistsDaOsSoApareceComVChecklist(): void
    {
        $fonte = self::fonte('views/os/partes/abas.php');

        $this->assertStringContainsString("'vChecklist'", $fonte);
        $this->assertStringContainsString('$mostrarChecklists', $fonte);
    }

    public function testPermissoesDoModuloEstaoNoCatalogo(): void
    {
        require_once APPPATH . 'helpers' . DIRECTORY_SEPARATOR . 'usuarios_helper.php';

        $codigos = permissoesCodigos();
        foreach (['vChecklist', 'aChecklist', 'eChecklist', 'dChecklist', 'cChecklist'] as $codigo) {
            $this->assertContains($codigo, $codigos);
        }
    }
}
