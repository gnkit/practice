<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Spreadsheet clients treat a string starting with =, +, - or @ as a formula
 * (CWE-1236). Prefixing an apostrophe keeps the value as literal text in
 * xlsx cells and CSV files alike.
 */
final class FormulaCell
{
    public static function escape(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
