<?php

namespace App\Support\Export;

use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a query as a UTF-8 CSV download (with BOM so Excel reads Malay/Chinese text).
 * Cells that a spreadsheet would run as a formula are prefixed with an apostrophe.
 */
final class CsvExport
{
    /**
     * @param  list<string>  $headers
     * @param  callable(mixed): list<scalar|null>  $row
     */
    public static function download(string $filename, array $headers, Builder $query, callable $row): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $query, $row) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ',', '"', '');
            $query->lazyById(200)->each(function ($model) use ($out, $row) {
                fputcsv($out, array_map([self::class, 'cell'], $row($model)), ',', '"', '');
            });
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public static function cell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
