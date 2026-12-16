<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Enums\UserStatus;
use App\Models\Diary;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreDiaryReviewerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $diary = $this->route('diary');
        $user = $this->user();

        if (! $diary instanceof Diary || $user === null) {
            return false;
        }

        return $diary->final_grade === null
            ? $user->can('manageReviewers', $diary)
            : $user->can('correctReviewersAfterPublication', $diary);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $published = $this->published();

        return [
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
                function (string $attribute, mixed $value, Closure $fail): void {
                    /** @var User|null $user */
                    $user = User::query()->find($value);

                    if ($user === null
                        || $user->status !== UserStatus::Active
                        || ! $user->hasRole('external_reviewer')) {
                        $fail(__('messages.validation.reviewer.not_allowed'));
                    }
                },
            ],
            'reason' => $published
                ? ['required', 'string', 'min:5', 'max:500']
                : ['sometimes', 'nullable', 'string', 'min:5', 'max:500'],
            'confirm' => $published
                ? ['required', 'boolean', 'accepted']
                : ['sometimes', 'boolean'],
        ];
    }

    private function published(): bool
    {
        $diary = $this->route('diary');

        return $diary instanceof Diary && $diary->final_grade !== null;
    }
}
