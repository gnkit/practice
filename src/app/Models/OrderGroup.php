<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\OrderGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $order_section_id
 * @property int $sort_order
 * @property int $group_id
 * @property string $group_label
 * @property string|null $program_label_kk
 * @property string|null $program_label_ru
 * @property-read OrderSection $section
 * @property-read Group $group
 * @property-read Collection<int, OrderGroupStudent> $students
 */
#[Fillable([
    'order_section_id',
    'sort_order',
    'group_id',
    'group_label',
    'program_label_kk',
    'program_label_ru',
])]
class OrderGroup extends Model
{
    /** @use HasFactory<OrderGroupFactory> */
    use HasFactory;

    /** @return BelongsTo<OrderSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(OrderSection::class, 'order_section_id');
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return HasMany<OrderGroupStudent, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(OrderGroupStudent::class)->orderBy('row_no');
    }
}
