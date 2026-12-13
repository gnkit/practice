<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $year
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 */
#[Fillable(['year', 'starts_on', 'ends_on'])]
class AcademicYear extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }
}
