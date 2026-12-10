<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * An assignment write rejected by its lifecycle state (locked by activity or
 * by publication).
 *
 * The service stays HTTP-agnostic: the stable `code` and the HTTP status are
 * rendered by Laravel's exception handler.
 */
final class AssignmentStateException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
        ], $this->status);
    }
}
