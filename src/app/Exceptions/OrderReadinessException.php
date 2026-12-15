<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A business-rule rejection with one or more machine-readable codes.
 * Used by order readiness and approval-route validation (spec 119).
 */
final class OrderReadinessException extends RuntimeException
{
    /**
     * @param  list<array{code: string, field: string, message: string}>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct($errors[0]['message'] ?? __('messages.orders.approval.invalid_route'));
    }

    public function render(): JsonResponse
    {
        /** @var array<string, list<string>> $fieldErrors */
        $fieldErrors = [];

        foreach ($this->errors as $error) {
            $fieldErrors[$error['field']][] = $error['message'];
        }

        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->errors[0]['code'] ?? 'order_not_ready',
            'errors' => $fieldErrors,
            'readiness' => $this->errors,
        ], 422);
    }

    public static function single(string $field, string $code, string $message): self
    {
        return new self([['code' => $code, 'field' => $field, 'message' => $message]]);
    }
}
