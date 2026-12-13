<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OrderGroupStudent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrderGroupStudent */
class OrderGroupStudentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var OrderGroupStudent $row */
        $row = $this->resource;

        return [
            'id' => $row->id,
            'row_no' => $row->row_no,
            'student_id' => $row->student_id,
            'student_name' => $this->whenLoaded('student', fn () => $row->student->full_name),
            'institution_id' => $row->institution_id,
            'place_label' => $row->place_label,
            'tutor_id' => $row->tutor_id,
            'tutor_name' => $this->whenLoaded('tutor', fn () => $row->tutor?->full_name),
            'supervisor_label' => $row->supervisor_label,
        ];
    }
}
