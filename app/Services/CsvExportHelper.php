<?php

namespace App\Services;

class CsvExportHelper
{
    public const DELIMITER_SEMICOLON = ';';
    public const DELIMITER_COMMA = ',';

    /**
     * Bangun string CSV UTF-8 (dengan BOM) agar rapi dibuka di Microsoft Excel Indonesia.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function build(array $headers, iterable $rows, string $delimiter = self::DELIMITER_SEMICOLON): string
    {
        $fp = fopen('php://temp', 'r+');
        fwrite($fp, "\xEF\xBB\xBF");

        self::writeRow($fp, $headers, $delimiter);

        foreach ($rows as $row) {
            self::writeRow($fp, $row, $delimiter);
        }

        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);

        return $csv;
    }

    /**
     * Tulis satu baris CSV secara aman (sanitasi formula injection & kompatibel PHP 8.4+).
     *
     * @param  resource  $handle
     * @param  array<int, mixed>  $row
     */
    public static function writeRow($handle, array $row, string $delimiter = self::DELIMITER_SEMICOLON): void
    {
        $sanitized = array_map(static fn ($value): string => self::sanitizeCell($value), $row);
        fputcsv($handle, $sanitized, $delimiter, '"', '');
    }

    /**
     * Tentukan delimiter berdasarkan query parameter opsional (default: titik koma untuk Excel Indonesia).
     */
    public static function resolveDelimiter(?string $requested): string
    {
        return $requested === 'comma' ? self::DELIMITER_COMMA : self::DELIMITER_SEMICOLON;
    }

    /**
     * Lindungi sel teks dari CSV Formula Injection (=, +, -, @, tab, CR) tanpa merusak angka atau strip tunggal '-'.
     */
    public static function sanitizeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $str = str_replace(["\r\n", "\r", "\n"], ' ', (string) $value);
        $trimmed = ltrim($str);

        if ($trimmed === '' || $trimmed === '-' || is_numeric($trimmed)) {
            return $str;
        }

        $firstChar = $trimmed[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t"], true)) {
            return "'" . $str;
        }

        return $str;
    }
}
