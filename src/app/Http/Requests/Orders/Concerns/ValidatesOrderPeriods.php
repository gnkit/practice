<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders\Concerns;

use Closure;

trait ValidatesOrderPeriods
{
    /**
     * @return array<string, mixed>
     */
    protected function periodsRules(): array
    {
        return [
            'periods' => ['nullable', 'array', 'max:50'],
            'periods.*.starts_on' => ['required', 'date_format:Y-m-d'],
            'periods.*.ends_on' => ['required', 'date_format:Y-m-d'],
            'periods.*' => [
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_array($value)) {
                        $fail(__('messages.validation.order.period_invalid'));

                        return;
                    }

                    $start = $value['starts_on'] ?? null;
                    $end = $value['ends_on'] ?? null;

                    if (is_string($start) && is_string($end) && $end < $start) {
                        $fail(__('messages.validation.order.period_reversed'));
                    }
                },
            ],
        ];
    }
}
