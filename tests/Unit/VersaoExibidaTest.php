<?php

/**
 * A versão mostrada no painel, no login e usada pelo atualizador vem de
 * application/config/config.php. No master (v6) ela não pode ser a da 5.x nem
 * a da 4.x: o atualizador ofereceria a release 5.3.x ou 4.55.x como
 * atualização (#2858). Aceita sufixo de pré-release (6.0.0-rc.1).
 */
final class VersaoExibidaTest extends MaposTestCase
{
    public function testVersaoDaV6NaoEhADaSerie5NemDa4x(): void
    {
        $codigo = (string) file_get_contents(APPPATH . 'config/config.php');
        $this->assertSame(1, preg_match("/\\\$config\\['app_version'\\]\\s*=\\s*'([^']+)'/", $codigo, $achado));

        $this->assertMatchesRegularExpression('/^6\.\d+\.\d+(-[0-9A-Za-z.]+)?$/', $achado[1]);
        $this->assertTrue(version_compare($achado[1], '5.3.3', '>'), 'A v6 não pode ser vista como mais antiga que a última 5.x.');
        $this->assertTrue(version_compare($achado[1], '4.55.2', '>'), 'A v6 não pode ser vista como mais antiga que a última 4.x.');
    }
}
