<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\OrderGroupStudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_group_id
 * @property int $row_no
 * @property int $student_id
 * @property int|null $institution_id
 * @property string $place_label
 * @property int|null $tutor_id
 * @property string $supervisor_label
 * @property-read OrderGroup $group
 * @property-read User $student
 * @property-read Institution|null $institution
 * @property-read User|null $tutor
 */
#[Fillable([
    'order_group_id',
    'row_no',
    'student_id',
    'institution_id',
    'place_label',
    'tutor_id',
    'supervisor_label',
])]
class OrderGroupStudent extends Model
{
    /** @use HasFactory<OrderGroupStudentFactory> */
    use HasFactory;

    /** @return BelongsTo<OrderGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(OrderGroup::class, 'order_group_id');
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /** @return BelongsTo<User, $this> */
    public function tutor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tutor_id');
    }
}
