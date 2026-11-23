<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $assignment_id
 * @property int $user_id
 * @property string $label
 * @property string $reviewer_name
 * @property string|null $reviewer_position
 * @property string|null $reviewer_degree
 * @property string|null $reviewer_organization
 * @property string $status
 * @property int|null $grade
 * @property string|null $comment
 * @property Carbon|null $graded_at
 * @property int|null $updated_by
 * @property-read Assignment $assignment
 * @property-read User $user
 */
#[Fillable([
    'assignment_id',
    'user_id',
    'label',
    'reviewer_name',
    'reviewer_position',
    'reviewer_degree',
    'reviewer_organization',
    'status',
    'grade',
    'comment',
    'graded_at',
    'updated_by',
])]
class AssignmentReviewer extends Model
{
    public const LABEL_SUPERVISOR = 'supervisor';

    public const LABEL_SUBJECT_TEACHER = 'subject_teacher';

    public const LABEL_CLASS_TEACHER = 'class_teacher';

    public const LABEL_OTHER = 'other';

    /** @return BelongsTo<Assignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'graded_at' => 'datetime',
            'grade' => 'integer',
        ];
    }
}
