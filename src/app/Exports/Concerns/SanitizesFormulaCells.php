<?php

declare(strict_types=1);

namespace App\Exports\Concerns;

use App\Support\FormulaCell;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Prevents user-controlled strings from becoming spreadsheet formulas.
 * PhpSpreadsheet treats a leading "=" as a formula; prefixing it with an
 * apostrophe keeps the cell text while Excel does not evaluate it.
 */
trait SanitizesFormulaCells
{
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $value = FormulaCell::escape($value);
        }

        return (new DefaultValueBinder)->bindValue($cell, $value);
    }
}
