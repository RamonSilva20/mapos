<?php

require_once dirname(__DIR__, 2) . '/scripts/arquivos-removidos.php';

/**
 * scripts/arquivos-removidos.php: a lista que vai no zip da release com o que
 * as versões anteriores tinham e a nova não tem mais. Roda contra um
 * repositório git temporário com tags de verdade.
 */
final class ArquivosRemovidosScriptTest extends MaposTestCase
{
    private string $repo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repo = sys_get_temp_dir() . '/mapos-removidos-' . bin2hex(random_bytes(4));
        mkdir($this->repo);
        $this->git('init -q');
    }

    protected function tearDown(): void
    {
        Github_updater::apagarPasta($this->repo);

        parent::tearDown();
    }

    private function git(string $comando): void
    {
        exec('cd ' . escapeshellarg($this->repo) . ' && git -c user.name=teste -c user.email=teste@example.com -c commit.gpgsign=false -c tag.gpgsign=false ' . $comando . ' 2>&1', $saida, $codigo);
        $this->assertSame(0, $codigo, $comando . ': ' . implode("\n", $saida));
    }

    /** @param list<string> $arquivos */
    private function versao(array $arquivos, ?string $tag): void
    {
        foreach (glob($this->repo . '/*') ?: [] as $caminho) {
            is_dir($caminho) ? Github_updater::apagarPasta($caminho) : unlink($caminho);
        }
        foreach ($arquivos as $arquivo) {
            if (! is_dir(dirname($this->repo . '/' . $arquivo))) {
                mkdir(dirname($this->repo . '/' . $arquivo), 0777, true);
            }
            file_put_contents($this->repo . '/' . $arquivo, $arquivo);
        }
        $this->git('add -A');
        $this->git('commit -q --allow-empty -m versao');
        if ($tag !== null) {
            $this->git('tag ' . $tag);
        }
    }

    public function testListaSoOQueUmaTagAnteriorTinhaEOCommitAtualNao(): void
    {
        $this->versao(['index.php', 'application/controllers/api/v1/OsController.php', 'application/helpers/api_helper.php', 'tests/Antigo.php', 'assets/img/Padrão.webp'], 'v5.3.3');
        $this->versao(['index.php', 'application/helpers/api_helper.php', 'application/libraries/Nova.php'], 'v5.3.4');
        $this->versao(['index.php', 'application/libraries/Nova.php', 'application/controllers/Api_v2.php'], null);

        $tags = tagsDasSeries($this->repo);
        $this->assertSame(['v5.3.3', 'v5.3.4'], $tags);

        $this->assertSame(
            ['application/controllers/api/v1/OsController.php', 'application/helpers/api_helper.php', 'assets/img/Padrão.webp'],
            arquivosRemovidos($this->repo, $tags, 'HEAD'),
            'Fora do zip (tests/) não entra; nomes com acento saem inteiros; o que o HEAD tem não entra.'
        );
    }

    public function testSoTagsDasSeriesV5EmDiante(): void
    {
        $this->versao(['a.php', 'velho.php'], 'v4.55.5');
        $this->versao(['a.php'], 'v5.0.0-beta.1');
        $this->versao(['a.php'], 'teste');
        $this->versao(['a.php'], 'v6.0.0-rc.1');

        $this->assertSame(['v5.0.0-beta.1', 'v6.0.0-rc.1'], tagsDasSeries($this->repo));
        $this->assertSame([], arquivosRemovidos($this->repo, tagsDasSeries($this->repo), 'HEAD'), 'A 4.x tem guia próprio: o velho.php não entra.');
    }

    public function testSemTagsDasSeriesNaoHaListaParaGerar(): void
    {
        $this->versao(['a.php', 'b.php'], 'v5.0.0');
        $this->versao(['a.php'], null);

        $this->assertSame(['b.php'], arquivosRemovidos($this->repo, tagsDasSeries($this->repo), 'HEAD'));

        $vazio = sys_get_temp_dir() . '/mapos-sem-tags-' . bin2hex(random_bytes(4));
        mkdir($vazio);
        exec('cd ' . escapeshellarg($vazio) . ' && git init -q 2>&1');
        try {
            $this->assertSame([], tagsDasSeries($vazio));
        } finally {
            Github_updater::apagarPasta($vazio);
        }
    }
}
