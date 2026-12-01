<?php

/**
 * Status de OS e vendas como pill-status (DESIGN.md: estado sempre com a
 * palavra). Cada status tem cor própria (#3044) para leitura rápida.
 *
 *     component('pill-status', osStatusPill($os->status))
 *     component('pill-status', vendaStatusPill($venda->status))
 *
 * Os status das OS são configuráveis (tabela os_status, os_status_helper.php);
 * os das vendas continuam fixos, os mesmos 9 da v5.
 */
if (! defined('VENDA_STATUS_VARIANTES')) {
    // Os status das vendas, na ordem do fluxo. Cor própria por status (#3044):
    // além das semânticas, azul-escuro (Finalizado) e roxo (Faturado).
    define('VENDA_STATUS_VARIANTES', [
        'Orçamento' => 'neutral',
        'Negociação' => 'warning',
        'Aberto' => 'success',
        'Aprovado' => 'info',
        'Em Andamento' => 'progress',
        'Aguardando Peças' => 'warning',
        'Finalizado' => 'azulescuro',
        'Faturado' => 'roxo',
        'Cancelado' => 'danger',
    ]);
}

if (! function_exists('osStatusPill')) {
    /**
     * Props do pill-status para o status de uma OS, com a cor configurada.
     * $cor (status_cor da linha, do JOIN) evita a busca na lista. Status
     * desconhecido aparece como está, em neutral.
     *
     * @return array{label: string, variant: string}
     */
    function osStatusPill(?string $status, ?string $cor = null): array
    {
        $status = trim((string) $status);
        $cor ??= osStatusPorNome($status)?->cor;

        return ['label' => $status !== '' ? $status : 'Sem status', 'variant' => in_array($cor, OS_STATUS_CORES, true) ? $cor : 'neutral'];
    }
}

if (! function_exists('osFaturadaPill')) {
    /**
     * Tag "Faturada" ao lado do status, quando a OS tem fatura mas o status
     * não é da etapa faturada (o Faturar foi configurado para outro status,
     * como Finalizado). null quando o status já diz isso ou não há fatura.
     *
     * @return array{label: string, variant: string}|null
     */
    function osFaturadaPill(object $os): ?array
    {
        return (int) ($os->faturado ?? 0) === 1 && osEtapa($os) !== 'faturada' ? ['label' => 'Faturada', 'variant' => 'roxo'] : null;
    }
}

if (! function_exists('vendaStatusPill')) {
    /**
     * Props do pill-status para o status de uma venda. Status desconhecido
     * aparece como está, em neutral.
     *
     * @return array{label: string, variant: string}
     */
    function vendaStatusPill(?string $status): array
    {
        $status = trim((string) $status);

        return ['label' => $status !== '' ? $status : 'Sem status', 'variant' => VENDA_STATUS_VARIANTES[$status] ?? 'neutral'];
    }
}

if (! function_exists('vendaFaturadaPill')) {
    /**
     * @return array{label: string, variant: string}
     */
    function vendaFaturadaPill($faturado): array
    {
        return (int) $faturado === 1 ? ['label' => 'Faturada', 'variant' => 'success'] : ['label' => 'Em aberto', 'variant' => 'warning'];
    }
}

if (! function_exists('dinheiro')) {
    /** Valor em reais: "R$ 1.234,50". */
    function dinheiro($valor): string
    {
        return 'R$ ' . number_format((float) $valor, 2, ',', '.');
    }
}

if (! function_exists('dataBr')) {
    /** Data AAAA-MM-DD (ou data e hora) em DD/MM/AAAA; vazio para data vazia ou zerada. */
    function dataBr(?string $data): string
    {
        $data = trim((string) $data);
        if ($data === '' || str_starts_with($data, '0000-00-00')) {
            return '';
        }

        $instante = strtotime($data);

        return $instante === false ? '' : date('d/m/Y', $instante);
    }
}

if (! function_exists('valorDecimal')) {
    /**
     * Valor digitado ("1.234,56", "1234,56" ou "1234.56") em decimal para o
     * banco ("1234.56"), ou null se não for um valor válido. Com vírgula, o
     * ponto é separador de milhar; sem vírgula, o ponto é o decimal.
     *
     * $digitosInteiros é o limite da coluna: DECIMAL(10,2) guarda 8 dígitos
     * antes da vírgula (até 99.999.999,99). Acima disso o MySQL sem modo
     * estrito cortaria o valor em silêncio, então ele é recusado aqui.
     */
    function valorDecimal($valor, int $digitosInteiros = 8): ?string
    {
        if (! is_string($valor) && ! is_numeric($valor)) {
            return null;
        }

        $texto = str_replace(['R$', ' ', "\u{00A0}"], '', trim((string) $valor));
        if (str_contains($texto, ',')) {
            $texto = str_replace(['.', ','], ['', '.'], $texto);
        }

        if (! preg_match('/^(\d+)(\.\d{1,2})?$/', $texto, $partes) || strlen(ltrim($partes[1], '0')) > $digitosInteiros) {
            return null;
        }

        return number_format((float) $texto, 2, '.', '');
    }
}
