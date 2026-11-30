<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Tulis baris CSV yang aman dibuka di Excel/Sheets: teks isian pengguna yang diawali
 * = + - @ tab atau CR diberi tanda kutip tunggal supaya tidak dijalankan sebagai rumus (CSV injection).
 */
final class CsvSafe
{
    /** @param resource $handle */
    public static function put($handle, array $row): void
    {
        fputcsv($handle, array_map(self::cell(...), $row));
    }

    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
