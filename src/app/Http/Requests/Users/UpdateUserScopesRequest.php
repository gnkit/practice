<?php

declare(strict_types=1);

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class UpdateUserScopesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->target()) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'scopes' => ['present', 'array', 'max:100'],
            'scopes.*.scope_type' => ['required', 'string', Rule::in(['faculty', 'department'])],
            'scopes.*.scope_id' => ['required', 'integer', 'min:1'],
        ];
    }

    private function target(): User
    {
        $target = $this->route('user');

        if (! $target instanceof User) {
            throw new NotFoundHttpException;
        }

        return $target;
    }
}
