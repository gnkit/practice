<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PracticeTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name_ru
 * @property string|null $name_kz
 * @property string|null $name_en
 */
#[Fillable(['name_ru', 'name_kz', 'name_en'])]
class PracticeType extends Model
{
    /** @use HasFactory<PracticeTypeFactory> */
    use HasFactory;

    use SoftDeletes;
}
