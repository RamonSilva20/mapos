<?php

/**
 * Gera o `arquivos-removidos.txt` que vai no zip da release: os arquivos que
 * existiram em alguma versão anterior (tags v5.* e v6.*) e que o commit atual
 * não tem mais. O atualizador pelo painel só grava arquivos, nunca apaga: sem
 * esta lista, controllers da API v1, bibliotecas e helpers que a v6 removeu
 * continuariam no servidor (e a v1, por exemplo, continuaria respondendo).
 * Github_updater::removerObsoletos() move esses arquivos para
 * application/cache/atualizacao em vez de apagá-los.
 *
 * Os caminhos que o zip da release nunca leva (.github, tests, docker...) ficam
 * de fora: não existem num servidor instalado pelo zip.
 *
 * Uso (na raiz do repositório, com as tags baixadas):
 *   php scripts/arquivos-removidos.php [--saida=arquivos-removidos.txt] [--ref=HEAD]
 */
const PREFIXOS_FORA_DO_ZIP = ['.git/', '.github/', 'node_modules/', 'tests/', 'docker/', 'scripts/', 'assets/src/'];

/** @return list<string> */
function linhasDoGit(string $raiz, string $comando): array
{
    $saida = shell_exec('cd ' . escapeshellarg($raiz) . ' && ' . $comando . ' 2>/dev/null');

    return $saida === null ? [] : array_values(array_filter(array_map('trim', explode("\n", $saida)), static fn (string $linha): bool => $linha !== ''));
}

/**
 * @param  list<string>  $tags
 * @return list<string> Caminhos de alguma das tags que não estão em $ref, ordenados
 */
function arquivosRemovidos(string $raiz, array $tags, string $ref): array
{
    $atuais = array_flip(arquivosDaRef($raiz, $ref));
    $removidos = [];

    foreach ($tags as $tag) {
        foreach (arquivosDaRef($raiz, $tag) as $caminho) {
            if (! isset($atuais[$caminho]) && ! foraDoZip($caminho)) {
                $removidos[$caminho] = true;
            }
        }
    }

    $lista = array_keys($removidos);
    sort($lista, SORT_STRING);

    return $lista;
}

/** @return list<string> */
function arquivosDaRef(string $raiz, string $ref): array
{
    // -z: nomes com acento ou espaço saem crus, separados por NUL.
    $saida = shell_exec('cd ' . escapeshellarg($raiz) . ' && git ls-tree -r -z --name-only ' . escapeshellarg($ref) . ' 2>/dev/null');

    return $saida === null || $saida === '' ? [] : array_values(array_filter(explode("\0", $saida), static fn (string $caminho): bool => $caminho !== ''));
}

function foraDoZip(string $caminho): bool
{
    foreach (PREFIXOS_FORA_DO_ZIP as $prefixo) {
        if (str_starts_with($caminho, $prefixo)) {
            return true;
        }
    }

    return false;
}

/** @return list<string> Tags v5.* e v6.* (inclusive pré-releases), da mais antiga à mais nova */
function tagsDasSeries(string $raiz): array
{
    $tags = array_values(array_filter(
        linhasDoGit($raiz, 'git tag -l "v*"'),
        static fn (string $tag): bool => preg_match('/^v([5-9]|\d{2,})\.\d+\.\d+(-[0-9A-Za-z.]+)?$/', $tag) === 1
    ));
    usort($tags, static fn (string $a, string $b): int => version_compare(ltrim($a, 'v'), ltrim($b, 'v')));

    return $tags;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $opcoes = getopt('', ['saida::', 'ref::']);
    $raiz = dirname(__DIR__);
    $ref = (string) ($opcoes['ref'] ?? 'HEAD');
    $saida = (string) ($opcoes['saida'] ?? $raiz . '/arquivos-removidos.txt');

    $tags = tagsDasSeries($raiz);
    if ($tags === []) {
        fwrite(STDERR, "Nenhuma tag v5.*/v6.* encontrada: faltou baixar as tags (git fetch --tags)?\n");
        exit(1);
    }

    $lista = arquivosRemovidos($raiz, $tags, $ref);
    file_put_contents($saida, implode("\n", $lista) . ($lista === [] ? '' : "\n"));
    fwrite(STDOUT, count($lista) . ' arquivo(s) removidos desde ' . count($tags) . " tag(s), gravados em {$saida}\n");
}
