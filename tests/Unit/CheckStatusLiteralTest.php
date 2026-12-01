<?php

/**
 * Trava contra nome de status de OS no código (scripts/check-status-literal.php):
 * as regras usam a etapa, porque o usuário pode renomear os status.
 */
final class CheckStatusLiteralTest extends MaposTestCase
{
    private string $raiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->raiz = sys_get_temp_dir() . '/mapos-status-literal-' . bin2hex(random_bytes(4));
        mkdir($this->raiz . '/application/controllers', 0777, true);
        mkdir($this->raiz . '/application/database/migrations', 0777, true);
        mkdir($this->raiz . '/application/vendor/x', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->raiz, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->raiz);
        parent::tearDown();
    }

    public function testContaSoStringsDoCodigoForaDeVendorEMigrations(): void
    {
        file_put_contents($this->raiz . '/application/controllers/Os.php', "<?php\n// Faturado no comentário não conta\nif (\$os->status === 'Cancelado' || \$x === \"Faturado\") {}\n\$ok = 'Cancelada';\nif (strtolower(\$os->status) !== 'cancelado') {}\n");
        file_put_contents($this->raiz . '/application/database/migrations/1_x.php', "<?php\n\$a = 'Faturado';\n");
        file_put_contents($this->raiz . '/application/vendor/x/y.php', "<?php\n\$a = 'Faturado';\n");

        $this->assertSame(['application/controllers/Os.php' => 3], statusLiteraisPorArquivo($this->raiz), 'Minúsculo também conta.');
    }

    public function testAcusaSoQuemPassaDoBaseline(): void
    {
        $this->assertSame([], statusLiteraisExcedentes(['a.php' => 2], ['a.php' => 2]));
        $this->assertSame(['a.php' => ['atual' => 3, 'permitido' => 2]], statusLiteraisExcedentes(['a.php' => 3], ['a.php' => 2]));
        $this->assertSame(['novo.php' => ['atual' => 1, 'permitido' => 0]], statusLiteraisExcedentes(['novo.php' => 1], []));
    }

    public function testORepositorioNaoTemNomeDeStatusNovo(): void
    {
        $baseline = (array) json_decode((string) file_get_contents(MAPOS_ROOT . '/status-literal-baseline.json'), true);

        $this->assertSame([], statusLiteraisExcedentes(statusLiteraisPorArquivo(MAPOS_ROOT), $baseline), 'Use a etapa do status. Rode php scripts/check-status-literal.php.');
        $this->assertArrayNotHasKey('application/controllers/Os.php', $baseline, 'O controller de OS não tem nenhum nome de status.');
        $this->assertArrayNotHasKey('application/models/Os_model.php', $baseline);
    }
}
