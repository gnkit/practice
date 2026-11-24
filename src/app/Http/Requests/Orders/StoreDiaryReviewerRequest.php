<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Diary;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreDiaryReviewerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $diary = $this->route('diary');

        return $diary instanceof Diary
            && $this->user() !== null
            && $this->user()->can('manageReviewers', $diary);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
                function (string $attribute, mixed $value, Closure $fail): void {
                    /** @var User|null $user */
                    $user = User::query()->find($value);

                    if ($user === null || ! $user->hasAnyRole(['teacher', 'subject_teacher', 'class_teacher'])) {
                        $fail('Пользователь не может быть оценивающим.');
                    }
                },
            ],
            'role' => ['required', 'string', 'in:predm,klruk,other'],
        ];
    }
}
