<?php

/**
 * Acusa nome de status de OS escrito no código ('Faturado', 'Cancelado'...).
 *
 * Os status da OS são configuráveis (tabela os_status): as regras leem a
 * etapa do status (os_status_helper.php), nunca o nome, que o usuário pode
 * trocar. Um 'Cancelado' novo no código de OS é uma regra que para de
 * funcionar quando alguém renomeia o status.
 *
 * Os usos legítimos (a lista fixa das vendas, a lista padrão da v5 usada nos
 * testes, exemplos da documentação da API) estão contados por arquivo em
 * status-literal-baseline.json. O teste falha quando um arquivo passa da
 * contagem. Só strings do código contam: o nome exato ou todo em minúsculas
 * (o strtolower(...) === 'cancelado'), menos 'faturado', que é nome de
 * coluna; comentários, não. As migrations ficam de fora (são o
 * retrato do banco na época).
 *
 * Uso:
 *   php scripts/check-status-literal.php                    verifica contra o baseline
 *   php scripts/check-status-literal.php --update-baseline  regrava o baseline
 */
const STATUS_LITERAIS = ['Orçamento', 'Negociação', 'Aberto', 'Aprovado', 'Em Andamento', 'Aguardando Peças', 'Finalizado', 'Faturado', 'Cancelado'];
const STATUS_LITERAIS_MINUSCULOS = ['orçamento', 'negociação', 'aberto', 'aprovado', 'em andamento', 'aguardando peças', 'finalizado', 'cancelado'];

/** Nome de status de OS: exato ou todo em minúsculas. */
function statusLiteral(string $texto): bool
{
    return in_array($texto, STATUS_LITERAIS, true) || in_array($texto, STATUS_LITERAIS_MINUSCULOS, true);
}

/**
 * Quantos nomes de status aparecem como string em cada arquivo PHP de
 * application/ (sem vendor e sem migrations).
 *
 * @return array<string, int> caminho relativo à raiz => quantidade
 */
function statusLiteraisPorArquivo(string $raiz): array
{
    $base = rtrim($raiz, '/') . '/application';
    $contagem = [];
    $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));

    foreach ($arquivos as $arquivo) {
        $caminho = str_replace('\\', '/', $arquivo->getPathname());
        if ($arquivo->getExtension() !== 'php' || str_contains($caminho, '/application/vendor/') || str_contains($caminho, '/application/database/migrations/')) {
            continue;
        }

        $total = 0;
        foreach (token_get_all((string) file_get_contents($caminho)) as $token) {
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING && statusLiteral(substr($token[1], 1, -1))) {
                $total++;
            }
        }
        if ($total > 0) {
            $contagem[substr($caminho, strlen(rtrim($raiz, '/')) + 1)] = $total;
        }
    }
    ksort($contagem);

    return $contagem;
}

/**
 * Arquivos que passaram do baseline.
 *
 * @param  array<string, int>  $atual
 * @param  array<string, int>  $baseline
 * @return array<string, array{atual: int, permitido: int}>
 */
function statusLiteraisExcedentes(array $atual, array $baseline): array
{
    $excedentes = [];
    foreach ($atual as $arquivo => $total) {
        if ($total > ($baseline[$arquivo] ?? 0)) {
            $excedentes[$arquivo] = ['atual' => $total, 'permitido' => $baseline[$arquivo] ?? 0];
        }
    }

    return $excedentes;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $raiz = dirname(__DIR__);
    $arquivoBaseline = $raiz . '/status-literal-baseline.json';
    $atual = statusLiteraisPorArquivo($raiz);

    if (in_array('--update-baseline', $_SERVER['argv'] ?? [], true)) {
        file_put_contents($arquivoBaseline, json_encode($atual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        echo 'Baseline regravado com ' . count($atual) . " arquivo(s).\n";
        exit(0);
    }

    $baseline = is_file($arquivoBaseline) ? (array) json_decode((string) file_get_contents($arquivoBaseline), true) : [];
    $excedentes = statusLiteraisExcedentes($atual, $baseline);
    if ($excedentes === []) {
        echo "Nenhum nome de status de OS novo no código.\n";
        exit(0);
    }

    foreach ($excedentes as $arquivo => $n) {
        echo "{$arquivo}: {$n['atual']} (o baseline permite {$n['permitido']})\n";
    }
    echo "Use a etapa do status (os_status_helper.php: osFechada, osCancelada, osStatusDasEtapas...) em vez do nome.\n";
    exit(1);
}
