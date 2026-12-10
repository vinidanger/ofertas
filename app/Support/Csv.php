<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** Exportação CSV compatível com Excel em português (BOM + ponto e vírgula). */
class Csv
{
    /**
     * @param array<string> $headers
     * @param iterable<array> $rows  pode ser um generator (cursor) para não carregar tudo na memória
     */
    public static function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => self::cell($v), $row), ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Valor seguro para planilha: números formatados e texto que começa com = + - @ (fórmula)
     * recebe um apóstrofo, para o Excel não executar (títulos de produto vêm de terceiros).
     */
    public static function cell(mixed $v): mixed
    {
        if (is_float($v)) {
            return number_format($v, 2, ',', '');
        }
        if (is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $v;
        }
        return $v;
    }
}
