<?php

declare(strict_types=1);

namespace App\Services\Imports;

use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Reads the first sheet of an uploaded spreadsheet into plain rows.
 * Header mapping is by name, never by column position.
 */
final class SpreadsheetReader
{
    /**
     * @return array{headers: list<string>, rows: list<array{line: int, values: array<string, string>}>}
     */
    public function read(string $path): array
    {
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $matrix = $sheet->toArray(null, true, false, false);

        $headerRow = null;
        $headers = [];

        foreach ($matrix as $index => $cells) {
            $normalized = array_map(
                static fn (mixed $value): string => self::normalizeHeader((string) $value),
                array_values($cells),
            );

            if (array_filter($normalized) === []) {
                continue;
            }

            $headerRow = $index;
            $headers = $normalized;
            break;
        }

        if ($headerRow === null) {
            throw new RuntimeException('Файл пуст: не найдена строка заголовков.');
        }

        $rows = [];

        foreach ($matrix as $index => $cells) {
            if ($index <= $headerRow) {
                continue;
            }

            $values = [];
            $isEmpty = true;

            foreach ($headers as $column => $header) {
                if ($header === '') {
                    continue;
                }

                $raw = $cells[$column] ?? null;
                $value = self::cellToString($raw);

                if ($value !== '') {
                    $isEmpty = false;
                }

                $values[$header] = $value;
            }

            if ($isEmpty) {
                continue;
            }

            $rows[] = ['line' => $index + 1, 'values' => $values];
        }

        return ['headers' => array_values(array_filter($headers)), 'rows' => $rows];
    }

    public static function normalizeHeader(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = str_replace('ё', 'е', $value);
        $value = preg_replace('/[^\p{L}\p{Nd}]+/u', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    private static function cellToString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_float($value) || is_int($value)) {
            return number_format((float) $value, 0, '', '');
        }

        return trim((string) $value);
    }
}
