<?php

declare(strict_types=1);

namespace App\Services\Imports;

use App\Exceptions\ImportFailureException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ZipArchive;

/**
 * Reads the first visible sheet of an uploaded spreadsheet into plain rows.
 * Header mapping is by name, never by column position. Other sheets are
 * ignored, including service sheets of legacy multi-sheet workbooks.
 */
final class SpreadsheetReader
{
    /**
     * @return array{headers: list<string>, rows: list<array{line: int, values: array<string, string>}>}
     */
    public function read(string $path): array
    {
        $this->assertArchiveIsNotABomb($path);

        try {
            $reader = IOFactory::createReaderForFile($path);
            /** @var list<array{worksheetName: string, lastColumnLetter: string, lastColumnIndex: int, totalRows: int, totalColumns: int, sheetState: string}> $sheets */
            $sheets = $reader->listWorksheetInfo($path);
        } catch (SpreadsheetException $exception) {
            // Never pass PhpSpreadsheet internals (zip paths, XML details) to
            // the API client; ImportController only sees this localized text.
            throw new ImportFailureException(__('messages.imports.read_failed'), 0, $exception);
        }

        $first = $this->firstVisibleSheet($sheets);
        $this->assertSheetDimensionsFit($first);

        try {
            // Only the first visible sheet is imported. Loading every sheet of
            // a legacy multi-sheet .xls can take minutes and time out (112).
            $reader->setLoadSheetsOnly([$first['worksheetName']]);
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);

            $spreadsheet = $reader->load($path);
        } catch (SpreadsheetException $exception) {
            throw new ImportFailureException(__('messages.imports.read_failed'), 0, $exception);
        }

        $sheet = $spreadsheet->getSheetByName($first['worksheetName'])
            ?? $spreadsheet->getActiveSheet();

        $this->assertSheetFits($sheet);

        $matrix = $sheet->toArray(null, true, false, false);

        // The workbook is no longer needed: keep only the plain array so the
        // 15k x 50 import does not retain two full copies in memory.
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet, $sheet);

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
            throw new ImportFailureException(__('messages.imports.sheet_empty'));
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

    /**
     * @param  list<array{worksheetName: string, lastColumnLetter: string, lastColumnIndex: int, totalRows: int, totalColumns: int, sheetState: string}>  $sheets
     * @return array{worksheetName: string, lastColumnLetter: string, lastColumnIndex: int, totalRows: int, totalColumns: int, sheetState: string}
     */
    private function firstVisibleSheet(array $sheets): array
    {
        foreach ($sheets as $sheet) {
            if (($sheet['sheetState'] ?? 'visible') === 'visible') {
                return $sheet;
            }
        }

        if ($sheets === []) {
            throw new ImportFailureException(__('messages.imports.sheet_empty'));
        }

        return $sheets[0];
    }

    /**
     * Reject an oversized sheet from workbook metadata before PhpSpreadsheet
     * materialises its cells. This is what keeps a legacy .xls with a huge
     * used range from burning the whole 300-second import budget.
     *
     * @param  array{worksheetName: string, lastColumnLetter: string, lastColumnIndex: int, totalRows: int, totalColumns: int, sheetState: string}  $sheet
     */
    private function assertSheetDimensionsFit(array $sheet): void
    {
        if ((int) $sheet['totalRows'] > (int) config('imports.max_rows') + 1) {
            throw new ImportFailureException(__('messages.imports.too_many_rows'));
        }

        if ((int) $sheet['totalColumns'] > (int) config('imports.max_columns')) {
            throw new ImportFailureException(__('messages.imports.too_many_columns'));
        }
    }

    /**
     * An xlsx is a zip archive: reject it before PhpSpreadsheet inflates a
     * compressed payload that is larger than the memory budget.
     */
    private function assertArchiveIsNotABomb(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return;
        }

        $total = 0;
        $limit = (int) config('imports.max_unpacked_bytes');

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);

            if ($stat === false) {
                continue;
            }

            $total += (int) ($stat['size'] ?? 0);

            if ($total > $limit) {
                $zip->close();

                throw new ImportFailureException(__('messages.imports.file_too_large'));
            }
        }

        $zip->close();
    }

    private function assertSheetFits(Worksheet $sheet): void
    {
        // +1 for the header row: the limit counts data rows, while
        // getHighestDataRow() includes the header.
        if ($sheet->getHighestDataRow() > (int) config('imports.max_rows') + 1) {
            throw new ImportFailureException(__('messages.imports.too_many_rows'));
        }

        if (Coordinate::columnIndexFromString($sheet->getHighestDataColumn()) > (int) config('imports.max_columns')) {
            throw new ImportFailureException(__('messages.imports.too_many_columns'));
        }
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
