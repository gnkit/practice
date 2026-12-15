<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderDocumentStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property OrderType $type
 * @property OrderStatus $status
 * @property string|null $number
 * @property string|null $title
 * @property string|null $preamble
 * @property string|null $basis
 * @property string|null $signatory_label
 * @property array<int, array{role: string, user_id: int|null}>|null $approval_route
 * @property string|null $academic_year
 * @property int|null $semester
 * @property int|null $practice_type_id
 * @property string $locale
 * @property Carbon|null $registered_at
 * @property Carbon|null $generated_at
 * @property string|null $document_path
 * @property string|null $generated_docx_path
 * @property string|null $generated_pdf_path
 * @property OrderDocumentStatus $document_status
 * @property string|null $document_error
 * @property-read Faculty|null $faculty
 * @property-read Department|null $department
 * @property-read User|null $author
 * @property-read Collection<int, OrderSection> $sections
 * @property-read Collection<int, OrderGroup> $groups
 * @property-read Collection<int, Assignment> $assignments
 * @property-read Collection<int, OrderPeriod> $periods
 */
#[Fillable([
    'type',
    'practice_type_id',
    'status',
    'number',
    'registered_at',
    'faculty_id',
    'department_id',
    'academic_year',
    'semester',
    'locale',
    'title',
    'preamble',
    'basis',
    'signatory_label',
    'approval_route',
    'author_id',
    'document_path',
    'generated_docx_path',
    'generated_pdf_path',
    'document_status',
    'document_error',
    'generated_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => OrderType::class,
            'status' => OrderStatus::class,
            'document_status' => OrderDocumentStatus::class,
            'approval_route' => 'array',
            'semester' => 'integer',
            'registered_at' => 'date',
            'generated_at' => 'datetime',
        ];
    }

    /** @return HasMany<OrderApproval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(OrderApproval::class)->orderBy('round')->orderBy('step');
    }

    /** @return HasMany<Assignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** @return HasMany<OrderPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(OrderPeriod::class)->orderBy('starts_on');
    }

    /** @return HasMany<OrderSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(OrderSection::class)->orderBy('sort_order');
    }

    /** @return HasManyThrough<OrderGroup, OrderSection, $this> */
    public function groups(): HasManyThrough
    {
        return $this->hasManyThrough(OrderGroup::class, OrderSection::class);
    }

    /** @return BelongsTo<PracticeType, $this> */
    public function practiceType(): BelongsTo
    {
        return $this->belongsTo(PracticeType::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<Faculty, $this> */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function isEditable(): bool
    {
        return $this->status === OrderStatus::Draft;
    }

    public function hasComposition(): bool
    {
        return $this->sections()->exists();
    }
}
