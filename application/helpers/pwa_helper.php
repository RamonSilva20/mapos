<?php

/**
 * Aplicativo instalável (PWA): manifest, service worker e as tags do <head>.
 *
 * Há dois aplicativos, cada um com o seu manifest: o painel e a área do
 * cliente. Os dois usam o mesmo service worker, registrado na raiz da
 * instalação (com ou sem subpasta, com ou sem o index.php na URL).
 *
 * As cores e os ícones saem de assets/img/pwa/, gerados por
 * scripts/build-pwa.mjs a partir de assets/src/tokens.css (o zip da release
 * não leva assets/src). Ver docs/pwa.md.
 */
if (! defined('PWA_PASTA')) {
    define('PWA_PASTA', 'assets/img/pwa/');
}

if (! function_exists('pwaContextos')) {
    /**
     * Aplicativos instaláveis: contexto => [rótulo, rota inicial, descrição].
     *
     * @return array<string, array{nome: string, rota: string, descricao: string}>
     */
    function pwaContextos(): array
    {
        return [
            'painel' => [
                'nome' => '',
                'rota' => '',
                'descricao' => 'Ordens de serviço, vendas, estoque e financeiro.',
            ],
            'cliente' => [
                'nome' => 'Área do cliente',
                'rota' => 'mine',
                'descricao' => 'Acompanhe suas ordens de serviço, compras e cobranças.',
            ],
        ];
    }
}

if (! function_exists('pwaContextoValido')) {
    function pwaContextoValido($contexto): bool
    {
        return is_string($contexto) && array_key_exists($contexto, pwaContextos());
    }
}

if (! function_exists('pwaEscopo')) {
    /**
     * Caminho da raiz da instalação, com barra no fim: o escopo do service
     * worker e do painel ("/" ou "/mapos/").
     */
    function pwaEscopo(string $baseUrl): string
    {
        $caminho = trim((string) (parse_url($baseUrl, PHP_URL_PATH) ?? ''), '/');

        return $caminho === '' ? '/' : '/' . $caminho . '/';
    }
}

if (! function_exists('pwaCaminho')) {
    /** Caminho (sem esquema e host) de uma URL da própria instalação. */
    function pwaCaminho(string $url): string
    {
        $caminho = (string) (parse_url($url, PHP_URL_PATH) ?? '/');
        $consulta = parse_url($url, PHP_URL_QUERY);

        return ($caminho === '' ? '/' : $caminho) . (is_string($consulta) && $consulta !== '' ? '?' . $consulta : '');
    }
}

if (! function_exists('pwaCores')) {
    /**
     * Cores do manifest e da meta theme-color (assets/img/pwa/cores.json).
     * Sem o arquivo (build não rodado), volta vazio e o navegador usa as
     * próprias.
     *
     * @return array{theme_color?: string, background_color?: string}
     */
    function pwaCores(string $raiz): array
    {
        $arquivo = rtrim($raiz, '/\\') . '/' . PWA_PASTA . 'cores.json';
        $dados = is_file($arquivo) ? json_decode((string) file_get_contents($arquivo), true) : null;
        $cores = [];

        foreach (['theme_color', 'background_color'] as $chave) {
            if (is_array($dados) && is_string($dados[$chave] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $dados[$chave])) {
                $cores[$chave] = $dados[$chave];
            }
        }

        return $cores;
    }
}

if (! function_exists('pwaNome')) {
    /** Nome do aplicativo de um contexto ("Map-OS" ou "Map-OS — Área do cliente"). */
    function pwaNome(string $contexto, string $nomeSistema): string
    {
        $nomeSistema = trim($nomeSistema) !== '' ? trim($nomeSistema) : 'Map-OS';
        $rotulo = pwaContextos()[$contexto]['nome'] ?? '';

        return $rotulo === '' ? $nomeSistema : $nomeSistema . ' — ' . $rotulo;
    }
}

if (! function_exists('pwaManifest')) {
    /**
     * Web App Manifest de um contexto.
     *
     * O id e o start_url são caminhos da própria instalação, então o mesmo
     * manifest vale com ou sem subpasta e com ou sem o index.php: as URLs
     * vêm de site_url(), que já sabe qual é o caso.
     *
     * @param  callable(string): string  $siteUrl
     * @param  array<string, string>     $cores    pwaCores()
     * @return array<string, mixed>
     */
    function pwaManifest(string $contexto, string $nomeSistema, callable $siteUrl, string $baseUrl, array $cores = []): array
    {
        if (! pwaContextoValido($contexto)) {
            throw new InvalidArgumentException("Contexto de PWA inválido: {$contexto}");
        }

        $info = pwaContextos()[$contexto];
        $inicio = pwaCaminho($siteUrl($info['rota']));
        $escopo = $contexto === 'painel' ? pwaEscopo($baseUrl) : $inicio;
        $icone = static fn (string $arquivo) => pwaCaminho($baseUrl . PWA_PASTA . $arquivo);
        $nome = pwaNome($contexto, $nomeSistema);

        return [
            'id' => $inicio,
            'name' => $nome,
            'short_name' => $contexto === 'painel' ? (trim($nomeSistema) !== '' ? trim($nomeSistema) : 'Map-OS') : $info['nome'],
            'description' => $info['descricao'],
            'lang' => 'pt-BR',
            'dir' => 'ltr',
            'start_url' => $inicio,
            'scope' => $escopo,
            'display' => 'standalone',
            'categories' => ['business', 'productivity'],
            'icons' => [
                ['src' => $icone('icone-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icone('icone-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icone('icone-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => $icone('icone.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
            ],
        ] + $cores;
    }
}

if (! function_exists('pwaServiceWorker')) {
    /**
     * Código do service worker com a configuração da instalação na frente
     * (self.MAPOS_PWA). A versão entra no texto, então uma atualização do
     * Map-OS muda o arquivo e o navegador instala o service worker novo.
     *
     * @param  array{versao: string, offline: string, precache: list<string>}  $config
     */
    function pwaServiceWorker(string $codigo, array $config): string
    {
        $json = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);

        return "self.MAPOS_PWA = {$json};\n" . $codigo;
    }
}
