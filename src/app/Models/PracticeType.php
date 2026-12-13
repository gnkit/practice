<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name_ru
 * @property string|null $name_kk
 * @property string|null $name_en
 */
#[Fillable(['code', 'name_ru', 'name_kk', 'name_en'])]
class PracticeType extends Model {}
