<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Diary;
use Illuminate\Foundation\Http\FormRequest;

class InviteReviewerByIinRequest extends FormRequest
{
    public function authorize(): bool
    {
        $diary = $this->route('diary');

        return $diary instanceof Diary
            && $this->user() !== null
            && $this->user()->can('inviteReviewer', $diary);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'iin' => ['required', 'digits:12'],
            'role' => ['nullable', 'string', 'in:external_reviewer'],
            'email' => ['nullable', 'email', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'first_name' => ['nullable', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
        ];
    }
}
