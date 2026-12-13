<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;
        $user = $request->user();

        return [
            'id' => $order->id,
            'number' => $order->number,
            'type' => $order->type->value,
            'status' => $order->status->value,
            'faculty_id' => $order->faculty_id,
            'department_id' => $order->department_id,
            'academic_year' => $order->academic_year,
            'semester' => $order->semester,
            'practice_type_id' => $order->practice_type_id,
            'practice_type' => $this->whenLoaded('practiceType', fn () => $order->practiceType === null ? null : [
                'id' => $order->practiceType->id,
                'code' => $order->practiceType->code,
                'name' => $order->practiceType->name_ru,
            ]),
            'locale' => $order->locale,
            'title' => $order->title,
            'registered_at' => $order->registered_at?->toDateString(),
            'document_status' => $order->document_status->value,
            'document_error' => $order->document_error,
            'has_document' => $order->document_path !== null,
            'has_docx' => $order->generated_docx_path !== null,
            'has_pdf' => $order->generated_pdf_path !== null,
            'assignments_count' => (int) $order->getAttribute('assignments_count'),
            'students_count' => (int) $order->getAttribute('students_count'),
            'sections_count' => (int) $order->getAttribute('sections_count'),
            'can_edit' => $user !== null && $user->can('update', $order),
            'can_delete' => $user !== null
                && $user->can('delete', $order)
                && (int) $order->getAttribute('assignments_total_count') === 0,
            'author' => $this->whenLoaded('author', fn () => $order->author === null ? null : [
                'id' => $order->author->id,
                'full_name' => $order->author->full_name,
            ]),
            'periods' => OrderPeriodResource::collection($this->whenLoaded('periods')),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }
}
