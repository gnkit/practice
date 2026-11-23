<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AssignmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property string|null $section_label
 * @property int $student_id
 * @property int $practice_type_id
 * @property int|null $program_id
 * @property string|null $program_code
 * @property string|null $program_name
 * @property int|null $group_id
 * @property string|null $group_name
 * @property int $course
 * @property string $language
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property Carbon|null $submission_deadline
 * @property string $place_name
 * @property int|null $institution_id
 * @property string|null $note
 * @property string $status
 * @property int|null $created_by
 * @property-read Order $order
 * @property-read User $student
 * @property-read PracticeType $practiceType
 * @property-read Institution|null $institution
 * @property-read Group|null $group
 */
#[Fillable([
    'order_id',
    'section_label',
    'student_id',
    'practice_type_id',
    'program_id',
    'program_code',
    'program_name',
    'group_id',
    'group_name',
    'course',
    'language',
    'starts_on',
    'ends_on',
    'submission_deadline',
    'place_name',
    'institution_id',
    'note',
    'status',
    'created_by',
])]
class Assignment extends Model
{
    /** @use HasFactory<AssignmentFactory> */
    use HasFactory;

    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** @return BelongsTo<PracticeType, $this> */
    public function practiceType(): BelongsTo
    {
        return $this->belongsTo(PracticeType::class);
    }

    /** @return BelongsTo<Program, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<AssignmentReviewer, $this> */
    public function reviewers(): HasMany
    {
        return $this->hasMany(AssignmentReviewer::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'submission_deadline' => 'date',
        ];
    }
}
