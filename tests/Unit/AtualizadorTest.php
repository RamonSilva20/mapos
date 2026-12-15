<?php

// A tela usa os helpers de URL do CodeIgniter, que o harness não carrega
// (mesmos de LoginViewTest).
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

require_once APPPATH . 'libraries/Github_updater.php';

/**
 * Atualizador por releases com verificação de integridade (#2871). O GitHub é
 * simulado por uma função HTTP; o projeto, por uma pasta temporária.
 */
final class AtualizadorTest extends MaposTestCase
{
    private string $raiz;

    /** @var array<string, string> url => corpo (JSON, .sha256) ou conteúdo do zip */
    private array $respostas = [];

    /** @var list<string> */
    private array $chamadas = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->raiz = sys_get_temp_dir() . '/mapos-atualizador-' . bin2hex(random_bytes(4));
        foreach (['application/cache', 'application/config', 'application/controllers', 'assets', 'install'] as $pasta) {
            mkdir($this->raiz . '/' . $pasta, 0777, true);
        }
        file_put_contents($this->raiz . '/index.php', "<?php // antigo\n");
        chmod($this->raiz . '/index.php', 0755);
        file_put_contents($this->raiz . '/application/.env', "APP_SECRET=nao-mexer\n");
        file_put_contents($this->raiz . '/application/config/config.php', "<?php\n\$config['app_version'] = '4.55.1';\n");
        file_put_contents($this->raiz . '/application/controllers/Os.php', "<?php // os antigo\n");
        file_put_contents($this->raiz . '/install/index.php', "instalador antigo\n");
        $this->respostas = [];
        $this->chamadas = [];
    }

    protected function tearDown(): void
    {
        Github_updater::apagarPasta($this->raiz);

        parent::tearDown();
    }

    private function atualizador(string $versao = '4.55.1', bool $prereleases = false): Github_updater
    {
        return new Github_updater([
            'raiz' => $this->raiz,
            'usuario' => 'dono',
            'repositorio' => 'mapos',
            'versao_atual' => $versao,
            'prereleases' => $prereleases,
            'ignorados' => [],
            'http' => function (string $url, ?string $destino = null): string {
                $this->chamadas[] = $url;
                if (! isset($this->respostas[$url])) {
                    throw new RuntimeException('URL inesperada: ' . $url);
                }
                if ($destino !== null) {
                    file_put_contents($destino, $this->respostas[$url]);

                    return '';
                }

                return $this->respostas[$url];
            },
        ]);
    }

    /** @param array<string, string> $arquivos */
    private function zip(array $arquivos): string
    {
        $caminho = tempnam(sys_get_temp_dir(), 'mapos-zip');
        $zip = new ZipArchive();
        $zip->open($caminho, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($arquivos as $nome => $conteudo) {
            $zip->addFromString($nome, $conteudo);
        }
        $zip->close();
        $conteudo = (string) file_get_contents($caminho);
        unlink($caminho);

        return $conteudo;
    }

    private function url(string $tag, string $arquivo): string
    {
        return 'https://github.com/dono/mapos/releases/download/' . $tag . '/' . $arquivo;
    }

    /**
     * Publica uma release no GitHub simulado.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function release(string $tag, string $zip, array $extra = [], ?string $sha = null): array
    {
        $this->respostas[$this->url($tag, $tag . '-release.zip')] = $zip;
        $this->respostas[$this->url($tag, $tag . '-release.zip.sha256')] = ($sha ?? hash('sha256', $zip)) . '  ' . $tag . '-release.zip';

        return $extra + [
            'tag_name' => $tag,
            'name' => 'Versão ' . $tag,
            'body' => "## O que mudou\n- Coisa nova",
            'draft' => false,
            'prerelease' => false,
            'published_at' => '2026-10-14T10:00:00Z',
            'assets' => [
                ['name' => $tag . '-release.zip', 'browser_download_url' => $this->url($tag, $tag . '-release.zip')],
                ['name' => $tag . '-release.zip.sha256', 'browser_download_url' => $this->url($tag, $tag . '-release.zip.sha256')],
            ],
        ];
    }

    /** @param list<array<string, mixed>> $releases */
    private function publicar(array $releases): void
    {
        $this->respostas['https://api.github.com/repos/dono/mapos/releases?per_page=20'] = json_encode($releases);
    }

    private function zipDaRelease(): string
    {
        return $this->zip([
            'index.php' => "<?php // novo\n",
            'application/controllers/Os.php' => "<?php // os novo\n",
            'application/controllers/Nova.php' => "<?php // nova\n",
            'application/config/config.php' => "<?php\n\$config['app_version'] = '4.0.0';\n",
            'application/.env' => "APP_SECRET=do-zip\n",
            'install/index.php' => "instalador do zip\n",
            'assets/uploads/x.png' => 'png',
        ]);
    }

    public function testEscolheAMaisNovaPelaVersaoIgnorandoRascunhoEPrerelease(): void
    {
        $zip = $this->zipDaRelease();
        $this->publicar([
            $this->release('v5.0.0-beta.2', $zip, ['prerelease' => true]),
            $this->release('v4.56.0', $zip),
            $this->release('v4.57.0', $zip, ['draft' => true]),
            $this->release('v4.55.2', $zip),
            $this->release('semversao', $zip),
        ]);

        $this->assertSame('v4.56.0', $this->atualizador()->ultimaRelease()['tag']);
        $this->assertSame('v4.56.0', $this->atualizador('4.55.1', true)->ultimaRelease()['tag'], 'Com a série ainda por atualizar, a beta da principal seguinte espera.');
        $this->assertSame('v5.0.0-beta.2', $this->atualizador('4.56.0', true)->ultimaRelease()['tag'], 'Com a série em dia, a beta aparece.');
    }

    public function testOferecePrimeiroAMaisNovaDaSerieEDepoisAVersaoPrincipalSeguinte(): void
    {
        $zip = $this->zipDaRelease();
        $this->publicar([
            $this->release('v6.0.0', $zip),
            $this->release('v5.3.4', $zip),
            $this->release('v5.3.3', $zip),
        ]);

        $this->assertSame('v5.3.4', $this->atualizador('5.3.2')->ultimaRelease()['tag'], 'Quem está na 5.x recebe a 5.3.4 antes da 6.0.0.');
        $this->assertSame('v5.3.4', $this->atualizador('5.3.3')->ultimaRelease()['tag']);
        $this->assertSame('v6.0.0', $this->atualizador('5.3.4')->ultimaRelease()['tag'], 'Série em dia: a versão principal seguinte.');
        $this->assertSame('v6.0.0', $this->atualizador('6.0.0-rc.1')->ultimaRelease()['tag']);

        $this->expectExceptionMessage('Essa não é mais a versão mais recente');
        $this->atualizador('5.3.2')->atualizar('v6.0.0', true);
    }

    public function testDevolveNullSemReleasesEErroComRespostaInesperada(): void
    {
        $this->publicar([]);
        $this->assertNull($this->atualizador()->ultimaRelease());
        $this->assertFalse($this->atualizador()->temAtualizacao(null));

        $this->respostas['https://api.github.com/repos/dono/mapos/releases?per_page=20'] = '{"message":"rate limit"}';
        $this->expectException(RuntimeException::class);
        $this->atualizador()->ultimaRelease();
    }

    public function testSoHaAtualizacaoSeAVersaoForMaiorQueAInstalada(): void
    {
        $this->publicar([$this->release('v4.55.1', $this->zipDaRelease())]);
        $this->assertFalse($this->atualizador('4.55.1')->temAtualizacao($this->atualizador()->ultimaRelease()));
        $this->assertTrue($this->atualizador('4.55.0')->temAtualizacao($this->atualizador()->ultimaRelease()));
        $this->assertFalse($this->atualizador('5.0.0')->temAtualizacao($this->atualizador()->ultimaRelease()));
        $this->assertTrue(version_compare('5.0.0', '5.0.0-beta.2', '>'), 'A estável vale mais que a beta.');
    }

    public function testAssetForaDoEnderecoOficialDaReleaseNaoEAceito(): void
    {
        $release = $this->release('v4.56.0', $this->zipDaRelease());
        $release['assets'][0]['browser_download_url'] = 'https://evil.example.com/v4.56.0-release.zip';
        $this->publicar([$release]);

        $info = $this->atualizador()->ultimaRelease();
        $this->assertSame('', $info['zip_url']);
        $this->expectExceptionMessage('não tem o zip e o arquivo .sha256');
        $this->atualizador()->baixarEConferir($info, $this->raiz . '/x.zip');
    }

    public function testHashQueNaoConfereDescartaOZip(): void
    {
        $this->publicar([$this->release('v4.56.0', $this->zipDaRelease(), [], str_repeat('a', 64))]);
        $destino = $this->raiz . '/baixado.zip';

        try {
            $this->atualizador()->baixarEConferir($this->atualizador()->ultimaRelease(), $destino);
            $this->fail('Devia recusar o zip.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SHA256 do zip baixado não confere', $e->getMessage());
            $this->assertFileDoesNotExist($destino);
        }
    }

    public function testArquivoSha256DeOutroZipOuMalFormadoERecusado(): void
    {
        $zip = $this->zipDaRelease();
        $this->publicar([$this->release('v4.56.0', $zip)]);

        $this->respostas[$this->url('v4.56.0', 'v4.56.0-release.zip.sha256')] = hash('sha256', $zip) . '  outro.zip';
        try {
            $this->atualizador()->baixarEConferir($this->atualizador()->ultimaRelease(), $this->raiz . '/a.zip');
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('outro arquivo', $e->getMessage());
        }

        $this->respostas[$this->url('v4.56.0', 'v4.56.0-release.zip.sha256')] = '<html>404</html>';
        $this->expectExceptionMessage('formato inesperado');
        $this->atualizador()->baixarEConferir($this->atualizador()->ultimaRelease(), $this->raiz . '/b.zip');
    }

    public function testDigestDaApiQueDiscordaDoSha256PublicadoCancela(): void
    {
        $zip = $this->zipDaRelease();
        $release = $this->release('v4.56.0', $zip);
        $release['assets'][0]['digest'] = 'sha256:' . str_repeat('b', 64);
        $this->publicar([$release]);

        $this->expectExceptionMessage('não conferem');
        $this->atualizador()->baixarEConferir($this->atualizador()->ultimaRelease(), $this->raiz . '/a.zip');
    }

    public function testDigestDaApiIgualAoShaPassa(): void
    {
        $zip = $this->zipDaRelease();
        $release = $this->release('v4.56.0', $zip);
        $release['assets'][0]['digest'] = 'sha256:' . hash('sha256', $zip);
        $this->publicar([$release]);

        $this->atualizador()->baixarEConferir($this->atualizador()->ultimaRelease(), $this->raiz . '/a.zip');
        $this->assertFileExists($this->raiz . '/a.zip');
    }

    public static function caminhosInseguros(): array
    {
        return [
            'sobe pastas' => ['../fora.php'],
            'no meio' => ['application/../../fora.php'],
            'absoluto' => ['/etc/cron.d/x'],
            'barra invertida' => ['application\\..\\x.php'],
            'unidade do Windows' => ['C:/x.php'],
            'byte nulo' => ["a\0b.php"],
        ];
    }

    #[PHPUnit\Framework\Attributes\DataProvider('caminhosInseguros')]
    public function testCaminhoInseguroEReconhecido(string $nome): void
    {
        $this->assertTrue(Github_updater::caminhoInseguro($nome));
    }

    public function testCaminhosNormaisPassam(): void
    {
        foreach (['index.php', 'application/controllers/Os.php', 'assets/dist/app.css', 'a..b/c.php'] as $nome) {
            $this->assertFalse(Github_updater::caminhoInseguro($nome), $nome);
        }
    }

    public function testExtracaoRecusaZipComCaminhoQueSaiDaPasta(): void
    {
        $zip = $this->raiz . '/mau.zip';
        $arquivo = new ZipArchive();
        $arquivo->open($zip, ZipArchive::CREATE);
        $arquivo->addFromString('ok.php', 'ok');
        $arquivo->addFromString('../fora.php', 'mau');
        $arquivo->close();

        try {
            $this->atualizador()->extrair($zip, $this->raiz . '/extraido');
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('caminho inválido', $e->getMessage());
            $this->assertFileDoesNotExist($this->raiz . '/fora.php');
            $this->assertFileDoesNotExist(dirname($this->raiz) . '/fora.php');
        }
    }

    public function testExtracaoRecusaLinkSimbolicoNoZip(): void
    {
        $zip = $this->raiz . '/link.zip';
        $arquivo = new ZipArchive();
        $arquivo->open($zip, ZipArchive::CREATE);
        $arquivo->addFromString('atalho', '/etc/passwd');
        $arquivo->setExternalAttributesName('atalho', ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $arquivo->close();

        $this->expectExceptionMessage('link simbólico');
        $this->atualizador()->extrair($zip, $this->raiz . '/extraido');
    }

    public function testExtracaoRecusaZipVazioEArquivoQueNaoEZip(): void
    {
        file_put_contents($this->raiz . '/lixo.zip', 'isto não é um zip');

        $this->expectExceptionMessage('Não foi possível abrir o zip');
        $this->atualizador()->extrair($this->raiz . '/lixo.zip', $this->raiz . '/extraido');
    }

    public function testNaoSobrescreveEnvUploadsNemInstall(): void
    {
        $atualizador = $this->atualizador();

        foreach (['application/.env', '.env', 'install/index.php', 'assets/uploads/x.png', 'assets/anexos/a/b.pdf', 'assets/arquivos/c.txt', 'assets/userImage/u.png', 'application/logs/log.php', 'application/cache/atualizacao/x'] as $caminho) {
            $this->assertTrue($atualizador->protegido($caminho), $caminho);
        }
        foreach (['index.php', 'application/config/config.php', 'assets/dist/app.css', 'assets/uploads2/x.png', 'installer.php', 'application/.env.example'] as $caminho) {
            $this->assertFalse($atualizador->protegido($caminho), $caminho);
        }
    }

    public function testAtualizacaoCompletaAplicaGravaAVersaoEGuardaBackup(): void
    {
        $this->publicar([$this->release('v4.56.0', $this->zipDaRelease())]);

        $resultado = $this->atualizador()->atualizar('v4.56.0');

        $this->assertSame('4.56.0', $resultado['versao']);
        $this->assertSame("<?php // novo\n", file_get_contents($this->raiz . '/index.php'));
        $this->assertSame("<?php // os novo\n", file_get_contents($this->raiz . '/application/controllers/Os.php'));
        $this->assertFileExists($this->raiz . '/application/controllers/Nova.php');
        $this->assertSame(0755, fileperms($this->raiz . '/index.php') & 0777, 'Quem já existia mantém o modo.');
        $this->assertStringContainsString("'4.56.0'", (string) file_get_contents($this->raiz . '/application/config/config.php'));
        // Intocados:
        $this->assertSame("APP_SECRET=nao-mexer\n", file_get_contents($this->raiz . '/application/.env'));
        $this->assertSame("instalador antigo\n", file_get_contents($this->raiz . '/install/index.php'));
        $this->assertFileDoesNotExist($this->raiz . '/assets/uploads/x.png');
        // Backup do que foi trocado, e pasta de trabalho limpa:
        $this->assertSame("<?php // antigo\n", file_get_contents($this->raiz . '/application/cache/atualizacao/' . $resultado['backup'] . '/index.php'));
        $this->assertSame([], glob($this->raiz . '/application/cache/atualizacao/*/release.zip') ?: []);
        $this->assertFileDoesNotExist($this->raiz . '/index.php.atualizando');
    }

    public function testMantemOPhpEscolhidoNoCpanelAoSubstituirOHtaccess(): void
    {
        $bloco = "# php -- BEGIN cPanel-generated handler, do not edit\n<IfModule mime_module>\n  AddHandler application/x-httpd-ea-php85 .php .php8 .phtml\n</IfModule>\n# php -- END cPanel-generated handler, do not edit\n";
        file_put_contents($this->raiz . '/.htaccess', $bloco . "\n# regras antigas\n");
        file_put_contents($this->raiz . '/application/.htaccess', "# interno antigo\n");
        $this->publicar([$this->release('v4.56.0', $this->zip([
            'index.php' => "<?php // novo\n",
            '.htaccess' => "# regras novas\n",
            'application/.htaccess' => "# interno novo\n",
        ]))]);

        $resultado = $this->atualizador()->atualizar('v4.56.0');

        $htaccess = (string) file_get_contents($this->raiz . '/.htaccess');
        $this->assertStringContainsString('AddHandler application/x-httpd-ea-php85', $htaccess);
        $this->assertStringContainsString('# regras novas', $htaccess);
        $this->assertStringNotContainsString('# regras antigas', $htaccess);
        $this->assertSame(1, substr_count($htaccess, 'BEGIN cPanel-generated handler'));
        $this->assertSame("# interno novo\n", file_get_contents($this->raiz . '/application/.htaccess'));
        $this->assertStringContainsString('# regras antigas', (string) file_get_contents($this->raiz . '/application/cache/atualizacao/' . $resultado['backup'] . '/.htaccess'));
        $this->assertFileDoesNotExist($this->raiz . '/.htaccess.atualizando');
    }

    public function testHtaccessSemBlocoDoCpanelFicaIgualAoDoZip(): void
    {
        file_put_contents($this->raiz . '/.htaccess', "# regras antigas\n");
        $this->publicar([$this->release('v4.56.0', $this->zip(['.htaccess' => "# regras novas\n"]))]);

        $this->atualizador()->atualizar('v4.56.0');

        $this->assertSame("# regras novas\n", file_get_contents($this->raiz . '/.htaccess'));
    }

    public function testFalhaNoMeioRestauraTudo(): void
    {
        $this->publicar([$this->release('v4.56.0', $this->zipDaRelease())]);
        // Um arquivo que o zip quer criar dentro de uma "pasta" que é um arquivo: a cópia falha.
        file_put_contents($this->raiz . '/application/controllers/Nova.php', 'era arquivo');
        mkdir($this->raiz . '/application/controllers/Nova.php.atualizando');

        try {
            $this->atualizador()->atualizar('v4.56.0');
            $this->fail('Devia falhar.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('restaurados', $e->getMessage());
        }

        $this->assertSame("<?php // antigo\n", file_get_contents($this->raiz . '/index.php'));
        $this->assertSame("<?php // os antigo\n", file_get_contents($this->raiz . '/application/controllers/Os.php'));
        $this->assertStringContainsString("'4.55.1'", (string) file_get_contents($this->raiz . '/application/config/config.php'));
    }

    public function testSoAtualizaParaAUltimaReleaseECancelaComHashRuim(): void
    {
        $this->publicar([$this->release('v4.56.0', $this->zipDaRelease())]);

        try {
            $this->atualizador()->atualizar('v4.50.0');
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('não é mais a versão mais recente', $e->getMessage());
        }

        $this->publicar([$this->release('v4.56.0', $this->zipDaRelease(), [], str_repeat('0', 64))]);
        try {
            $this->atualizador()->atualizar('v4.56.0');
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SHA256', $e->getMessage());
        }
        $this->assertSame("<?php // antigo\n", file_get_contents($this->raiz . '/index.php'), 'Nada foi alterado.');
        $this->assertSame([], glob($this->raiz . '/application/cache/atualizacao/*/release.zip') ?: []);
    }

    public function testNaoAtualizaQuemJaEstaNaVersao(): void
    {
        $this->publicar([$this->release('v4.55.1', $this->zipDaRelease())]);

        $this->expectExceptionMessage('já está na versão');
        $this->atualizador('4.55.1')->atualizar('v4.55.1');
    }

    public function testUmaAtualizacaoPorVez(): void
    {
        $this->publicar([$this->release('v4.56.0', $this->zipDaRelease())]);
        mkdir($this->raiz . '/application/cache/atualizacao', 0777, true);
        $outra = fopen($this->raiz . '/application/cache/atualizacao/atualizacao.lock', 'c');
        flock($outra, LOCK_EX);

        try {
            $this->atualizador()->atualizar('v4.56.0');
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('em andamento', $e->getMessage());
        } finally {
            fclose($outra);
        }
    }

    public function testHttpSoAceitaHttps(): void
    {
        $this->expectExceptionMessage('Endereço de atualização inválido');
        (new Github_updater(['raiz' => $this->raiz, 'usuario' => 'dono', 'repositorio' => 'mapos', 'versao_atual' => '1.0.0', 'prereleases' => false, 'ignorados' => []]))->requisitar('http://github.com/x');
    }

    public function testVersaoPrincipalNovaSoAtualizaComConfirmacao(): void
    {
        $this->publicar([$this->release('v5.0.0', $this->zipDaRelease())]);
        $atualizador = $this->atualizador('4.55.1');
        $release = $atualizador->ultimaRelease();

        $this->assertTrue($atualizador->temAtualizacao($release));
        $this->assertTrue($atualizador->mudaVersaoPrincipal($release));
        $this->assertSame('https://github.com/dono/mapos/blob/v5.0.0/docs/migracao-4x-para-5.md', $atualizador->guiaDaVersaoPrincipal($release));

        try {
            $atualizador->atualizar('v5.0.0');
            $this->fail('Sem confirmar, a versão principal nova não é aplicada.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('nova versão principal', $e->getMessage());
        }
        $this->assertSame("<?php // antigo\n", file_get_contents($this->raiz . '/index.php'), 'Nada foi trocado.');
        $this->assertSame([], array_filter($this->chamadas, static fn (string $url): bool => str_ends_with($url, '-release.zip')), 'Nem baixou o zip.');

        $this->assertSame('5.0.0', $this->atualizador('4.55.1')->atualizar('v5.0.0', true)['versao']);
    }

    public function testMesmaVersaoPrincipalNaoPedeConfirmacao(): void
    {
        $this->publicar([$this->release('v4.56.0', $this->zipDaRelease())]);
        $atualizador = $this->atualizador('4.55.1');

        $this->assertFalse($atualizador->mudaVersaoPrincipal($atualizador->ultimaRelease()));
        $this->assertFalse($atualizador->mudaVersaoPrincipal(null));
        $this->assertSame(6, Github_updater::versaoPrincipal('v6.0.0-beta.1'));
        $this->assertSame(5, Github_updater::versaoPrincipal('5.3.2'));
    }

    public function testBetaDaVersaoPrincipalNovaSoComPreReleasesEConfirmacao(): void
    {
        $zip = $this->zipDaRelease();
        $this->publicar([$this->release('v5.0.0-beta.1', $zip, ['prerelease' => true]), $this->release('v4.56.0', $zip)]);

        $this->assertSame('v4.56.0', $this->atualizador('4.55.1')->ultimaRelease()['tag'], 'Sem UPDATER_PRERELEASES a beta nem aparece.');
        $this->assertFalse($this->atualizador('4.56.0')->temAtualizacao($this->atualizador('4.56.0')->ultimaRelease()));

        $comBetas = $this->atualizador('4.56.0', true);
        $this->assertTrue($comBetas->mudaVersaoPrincipal($comBetas->ultimaRelease()));
        $this->expectException(RuntimeException::class);
        $comBetas->atualizar('v5.0.0-beta.1');
    }

    // --- Arquivos que a versão nova removeu --------------------------------

    private function arquivoNaRaiz(string $relativo, string $conteudo = 'antigo'): void
    {
        if (! is_dir(dirname($this->raiz . '/' . $relativo))) {
            mkdir(dirname($this->raiz . '/' . $relativo), 0777, true);
        }
        file_put_contents($this->raiz . '/' . $relativo, $conteudo);
    }

    public function testRemoverObsoletosMoveOsArquivosDaListaEFechaAsPastasVazias(): void
    {
        $this->arquivoNaRaiz('application/controllers/api/v1/OsController.php');
        $this->arquivoNaRaiz('application/controllers/api/v1/client/ClientOsController.php');
        $this->arquivoNaRaiz('application/controllers/api/index.html');
        $this->arquivoNaRaiz('application/helpers/api_helper.php');

        $lista = "# comentário\n\napplication/controllers/api/v1/OsController.php\r\napplication/controllers/api/v1/client/ClientOsController.php\napplication/controllers/api/index.html\napplication/helpers/api_helper.php\napplication/helpers/ja_removido.php\n";
        $destino = $this->raiz . '/application/cache/atualizacao/removidos-teste';
        $resultado = $this->atualizador('5.3.4')->removerObsoletos($lista, $destino);

        $this->assertSame(4, $resultado['movidos']);
        $this->assertSame(0, $resultado['falhas']);
        $this->assertFileDoesNotExist($this->raiz . '/application/controllers/api/v1/OsController.php');
        $this->assertDirectoryDoesNotExist($this->raiz . '/application/controllers/api', 'A pasta que ficou vazia sai.');
        $this->assertDirectoryExists($this->raiz . '/application/controllers', 'As pastas com outros arquivos ficam.');
        $this->assertFileExists($this->raiz . '/application/controllers/Os.php');
        $this->assertSame('antigo', file_get_contents($destino . '/application/controllers/api/v1/OsController.php'), 'Foi movido, não apagado.');

        $this->assertSame(0, $this->atualizador('5.3.4')->removerObsoletos($lista, $destino)['movidos'], 'Rodar de novo não faz nada.');
    }

    public function testRemoverObsoletosNaoMexeEmProtegidosNemForaDaRaiz(): void
    {
        $this->arquivoNaRaiz('application/.env', 'SEGREDO');
        $this->arquivoNaRaiz('install/index.php');
        $this->arquivoNaRaiz('assets/uploads/anexo.png');
        $this->arquivoNaRaiz('assets/img/logo-mapos.png', 'logo do cliente');
        $this->arquivoNaRaiz('application/cache/atualizacao/backup/x.php');
        $fora = sys_get_temp_dir() . '/mapos-fora-' . bin2hex(random_bytes(4));
        mkdir($fora);
        file_put_contents($fora . '/segredo.txt', 'fora do projeto');
        symlink($fora, $this->raiz . '/application/atalho');
        symlink($fora . '/segredo.txt', $this->raiz . '/application/link.php');

        try {
            $lista = implode("\n", [
                'application/.env', 'install/index.php', 'assets/uploads/anexo.png', 'assets/img/logo-mapos.png',
                'application/cache/atualizacao/backup/x.php', '../mapos-fora/segredo.txt', '/etc/hostname',
                'application/atalho/segredo.txt', 'application/link.php', 'application/controllers',
            ]);
            $resultado = $this->atualizador('5.3.4')->removerObsoletos($lista, $this->raiz . '/application/cache/atualizacao/removidos-teste');

            $this->assertSame(0, $resultado['movidos']);
            foreach (['application/.env', 'install/index.php', 'assets/uploads/anexo.png', 'assets/img/logo-mapos.png', 'application/cache/atualizacao/backup/x.php', 'application/controllers/Os.php'] as $arquivo) {
                $this->assertFileExists($this->raiz . '/' . $arquivo, $arquivo);
            }
            $this->assertSame('fora do projeto', file_get_contents($fora . '/segredo.txt'), 'Um link simbólico não leva para fora do projeto.');
            $this->assertTrue(is_link($this->raiz . '/application/link.php'));
        } finally {
            unlink($this->raiz . '/application/atalho');
            unlink($this->raiz . '/application/link.php');
            Github_updater::apagarPasta($fora);
        }
    }

    public function testAtualizarMoveOsObsoletosDaListaDoZip(): void
    {
        $this->arquivoNaRaiz('application/controllers/api/v1/OsController.php');
        $zip = $this->zip([
            'index.php' => "<?php // novo\n",
            'application/config/config.php' => "<?php\n\$config['app_version'] = '6.0.0';\n",
            Github_updater::LISTA_REMOVIDOS => "application/controllers/api/v1/OsController.php\n",
        ]);
        $this->publicar([$this->release('v4.56.0', $zip)]);

        $resultado = $this->atualizador()->atualizar('v4.56.0');

        $this->assertSame(1, $resultado['removidos']);
        $this->assertFileDoesNotExist($this->raiz . '/application/controllers/api/v1/OsController.php');
        $this->assertFileExists($this->raiz . '/' . Github_updater::LISTA_REMOVIDOS, 'A lista fica na raiz para o "Atualizar banco".');
        $this->assertCount(1, glob($this->raiz . '/application/cache/atualizacao/removidos-*/application/controllers/api/v1/OsController.php'));
    }

    public function testAtualizarSemListaNoZipNaoRemoveNada(): void
    {
        $this->arquivoNaRaiz('application/controllers/api/v1/OsController.php');
        $this->publicar([$this->release('v4.56.0', $this->zipDaRelease())]);

        $this->assertSame(0, $this->atualizador()->atualizar('v4.56.0')['removidos']);
        $this->assertFileExists($this->raiz . '/application/controllers/api/v1/OsController.php');
    }

    public function testRemoverObsoletosDaRaizUsaAListaQueFicouNoServidor(): void
    {
        $atualizador = $this->atualizador('6.0.0');
        $this->assertSame(0, $atualizador->removerObsoletosDaRaiz()['movidos'], 'Sem a lista, nada acontece.');

        $this->arquivoNaRaiz('application/libraries/REST_Controller.php');
        $this->arquivoNaRaiz(Github_updater::LISTA_REMOVIDOS, "application/libraries/REST_Controller.php\n");

        $this->assertSame(1, $atualizador->removerObsoletosDaRaiz()['movidos']);
        $this->assertFileDoesNotExist($this->raiz . '/application/libraries/REST_Controller.php');
        $this->assertSame(0, $atualizador->removerObsoletosDaRaiz()['movidos']);
    }

    // --- Confirmação da 5.x para a 6.x só para quem usou a API v1 ---------

    private function atualizadorDaSerie5(?string $ultimoUso, string $versao = '5.3.4'): Github_updater
    {
        return new Github_updater([
            'raiz' => $this->raiz,
            'usuario' => 'dono',
            'repositorio' => 'mapos',
            'versao_atual' => $versao,
            'prereleases' => false,
            'ignorados' => [],
            'uso_api_antiga' => static fn (): ?string => $ultimoUso,
            'http' => function (string $url, ?string $destino = null): string {
                if ($destino !== null) {
                    file_put_contents($destino, $this->respostas[$url]);

                    return '';
                }

                return $this->respostas[$url];
            },
        ]);
    }

    public function testDa5xParaA6xSemUsoDaApiV1NaoPedeConfirmacao(): void
    {
        $this->publicar([$this->release('v6.0.0', $this->zipDaRelease())]);
        $atualizador = $this->atualizadorDaSerie5(null);
        $release = $atualizador->ultimaRelease();

        $this->assertTrue($atualizador->mudaVersaoPrincipal($release), 'A tela ainda avisa e mostra o guia.');
        $this->assertFalse($atualizador->exigeConfirmacao($release));
        $this->assertSame('6.0.0', $atualizador->atualizar('v6.0.0')['versao'], 'Sem confirmar, atualiza.');
    }

    public function testDa5xParaA6xComUsoDaApiV1PedeConfirmacao(): void
    {
        $this->publicar([$this->release('v6.0.0', $this->zipDaRelease())]);
        $atualizador = $this->atualizadorDaSerie5('2026-12-01 10:00:00');
        $release = $atualizador->ultimaRelease();

        $this->assertTrue($atualizador->exigeConfirmacao($release));
        try {
            $atualizador->atualizar('v6.0.0');
            $this->fail('A API v1 está em uso: sem confirmar, não atualiza.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('nova versão principal', $e->getMessage());
        }
        $this->assertSame("<?php // antigo\n", file_get_contents($this->raiz . '/index.php'));

        $this->assertSame('6.0.0', $this->atualizadorDaSerie5('2026-12-01 10:00:00')->atualizar('v6.0.0', true)['versao']);
    }

    public function testOutrasTrocasDeVersaoPrincipalPedemSempreAConfirmacao(): void
    {
        $this->publicar([$this->release('v7.0.0', $this->zipDaRelease())]);
        $atualizador = $this->atualizadorDaSerie5(null, '6.0.0');

        $this->assertTrue($atualizador->exigeConfirmacao($atualizador->ultimaRelease()));
        $this->assertFalse($atualizador->exigeConfirmacao(null));
        $this->assertFalse($this->atualizadorDaSerie5(null, '5.3.3')->exigeConfirmacao(['versao' => '5.3.4', 'tag' => 'v5.3.4']), 'Dentro da série nunca pede.');
    }

    private function bancoComTabelasDaApiV1(): void
    {
        $this->db->query('CREATE TABLE api_refresh_tokens (id INTEGER PRIMARY KEY, criado_em TEXT, usado_em TEXT)');
        $this->db->query('CREATE TABLE api_rate_limit (chave TEXT, janela INTEGER, total INTEGER)');
    }

    private function atualizadorComBanco(): Github_updater
    {
        $atualizador = $this->atualizadorDaSerie5(null);
        // Sem a opção de teste, vale a consulta ao banco.
        $consulta = new ReflectionProperty($atualizador, 'usoDaApiAntiga');
        $consulta->setValue($atualizador, [$atualizador, 'consultarUsoDaApiAntiga']);
        $atualizador->ci = (object) ['db' => $this->db];

        return $atualizador;
    }

    public function testUsoDaApiV1LidoDoBancoSoDentroDaJanela(): void
    {
        require_once APPPATH . 'helpers/general_helper.php';
        $anterior = $_ENV['API_ENABLED'] ?? null;
        $_ENV['API_ENABLED'] = 'true';

        try {
            $this->bancoComTabelasDaApiV1();
            $this->assertNull($this->atualizadorComBanco()->ultimoUsoDaApiAntiga(), 'Tabelas vazias: ninguém usou.');

            $this->db->query('INSERT INTO api_refresh_tokens (criado_em, usado_em) VALUES (?, NULL)', [date('Y-m-d H:i:s', strtotime('-120 days'))]);
            $this->assertNull($this->atualizadorComBanco()->ultimoUsoDaApiAntiga(), 'Uso de 120 dias atrás já não conta.');

            $recente = date('Y-m-d H:i:s', strtotime('-10 days'));
            $this->db->query('INSERT INTO api_refresh_tokens (criado_em, usado_em) VALUES (?, ?)', [date('Y-m-d H:i:s', strtotime('-100 days')), $recente]);
            $this->assertSame($recente, $this->atualizadorComBanco()->ultimoUsoDaApiAntiga(), 'O uso do refresh token conta.');

            $_ENV['API_ENABLED'] = 'false';
            $this->assertNull($this->atualizadorComBanco()->ultimoUsoDaApiAntiga(), 'Com a API desligada, a v1 não está em uso.');
        } finally {
            $anterior === null ? $this->limparApiEnv() : $_ENV['API_ENABLED'] = $anterior;
        }
    }

    public function testRequisicoesRecentesDaApiV1ContamComoUso(): void
    {
        require_once APPPATH . 'helpers/general_helper.php';
        $anterior = $_ENV['API_ENABLED'] ?? null;
        $_ENV['API_ENABLED'] = 'true';

        try {
            $this->bancoComTabelasDaApiV1();
            $this->db->query('INSERT INTO api_rate_limit (chave, janela, total) VALUES (?, ?, 3)', ['x', intdiv(time(), 60) - 60]);
            $this->assertNull($this->atualizadorComBanco()->ultimoUsoDaApiAntiga(), 'Janela de uma hora atrás já é velha.');

            $this->db->query('INSERT INTO api_rate_limit (chave, janela, total) VALUES (?, ?, 1)', ['y', intdiv(time(), 60)]);
            $this->assertNotNull($this->atualizadorComBanco()->ultimoUsoDaApiAntiga());
        } finally {
            $anterior === null ? $this->limparApiEnv() : $_ENV['API_ENABLED'] = $anterior;
        }
    }

    private function limparApiEnv(): void
    {
        unset($_ENV['API_ENABLED']);
    }

    public function testTelaSemUsoDaApiMostraSoOAvisoSemACaixaDeConfirmacao(): void
    {
        $release = ['tag' => 'v6.0.0', 'versao' => '6.0.0', 'nome' => 'v6', 'notas' => 'API v2', 'prerelease' => false, 'publicada_em' => '2026-12-10T10:00:00Z'];
        $guia = 'https://github.com/dono/mapos/blob/v6.0.0/docs/migracao-5x-para-6.md';

        $semUso = $this->renderizarTela(['release' => $release, 'versao_principal' => true, 'guia_versao_principal' => $guia, 'exige_confirmacao' => false]);
        $this->assertStringContainsString('não foi usada nos últimos 90 dias', $semUso);
        $this->assertStringContainsString('href="' . $guia . '"', $semUso);
        $this->assertStringNotContainsString('confirmar_versao_principal', $semUso);

        $comUso = $this->renderizarTela(['release' => $release, 'versao_principal' => true, 'guia_versao_principal' => $guia, 'exige_confirmacao' => true, 'ultimo_uso_api' => '2026-12-01 10:00:00']);
        $this->assertStringContainsString('a API v1 foi usada em 01/12/2026', $comUso);
        $this->assertStringContainsString('confirmar_versao_principal', $comUso);
    }

    private function renderizarTela(array $dados): string
    {
        $contexto = new class() {
            public object $security;

            public function __construct()
            {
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
        $render = function (array $__dados) {
            extract($__dados);
            ob_start();
            try {
                include APPPATH . 'views/mapos/atualizacao.php';
            } finally {
                $html = (string) ob_get_clean();
            }

            return $html;
        };

        return Closure::bind($render, $contexto, $contexto::class)($dados + [
            'versao_atual' => '5.3.2',
            'tem_atualizacao' => true,
            'problemas' => [],
            'erro' => null,
            'versao_principal' => false,
            'guia_versao_principal' => null,
            'exige_confirmacao' => true,
            'ultimo_uso_api' => null,
        ]);
    }

    public function testTelaDeVersaoPrincipalNovaMostraOGuiaEPedeConfirmacao(): void
    {
        $release = ['tag' => 'v6.0.0-beta.1', 'versao' => '6.0.0-beta.1', 'nome' => 'v6', 'notas' => 'API v2', 'prerelease' => true, 'publicada_em' => '2026-12-10T10:00:00Z'];
        $html = $this->renderizarTela(['release' => $release, 'versao_principal' => true, 'guia_versao_principal' => 'https://github.com/dono/mapos/blob/v6.0.0-beta.1/docs/migracao-5x-para-6.md']);

        $this->assertStringContainsString('Nova versão principal', $html);
        $this->assertStringContainsString('href="https://github.com/dono/mapos/blob/v6.0.0-beta.1/docs/migracao-5x-para-6.md"', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="confirmar_versao_principal"[^>]*>/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="confirmar_versao_principal"[^>]*form="form-atualizar-mapos"|<input[^>]*form="form-atualizar-mapos"[^>]*name="confirmar_versao_principal"/', $html, 'A caixa vai junto no POST do formulário escondido.');

        $mesmaPrincipal = $this->renderizarTela(['release' => ['versao' => '5.4.0', 'tag' => 'v5.4.0'] + $release]);
        $this->assertStringNotContainsString('confirmar_versao_principal', $mesmaPrincipal);
    }

    public function testTelaEControllerUsamAReleaseNaoOBranch(): void
    {
        $biblioteca = (string) file_get_contents(APPPATH . 'libraries/Github_updater.php');
        $this->assertStringNotContainsString('zipball', $biblioteca);
        $this->assertStringNotContainsString('/branches', $biblioteca);
        $this->assertStringNotContainsString('shell_exec', $biblioteca);
        $this->assertStringNotContainsString('current_commit', (string) file_get_contents(APPPATH . 'config/github_updater.php'));

        $controller = (string) file_get_contents(APPPATH . 'controllers/Mapos.php');
        $this->assertStringContainsString("github_updater->atualizar((string) \$this->input->post('versao'), \$this->input->post('confirmar_versao_principal') === '1')", $controller);

        $tela = (string) file_get_contents(APPPATH . 'views/mapos/atualizacao.php');
        $this->assertStringContainsString("e(mb_strimwidth(\$notas", $tela, 'O changelog sai escapado.');
        $this->assertStringContainsString('<pre class=', $tela, 'O pre guarda as quebras de linha do changelog (o hook de compressão do HTML preserva só pre, textarea e script).');
        $this->assertStringContainsString('O que mudou', $tela);

        $configurar = (string) file_get_contents(APPPATH . 'views/mapos/configurar.php');
        $this->assertStringNotContainsString('são apagadas', $configurar);
    }
}
