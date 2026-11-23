<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class AssignmentOverlapException extends RuntimeException
{
    /**
     * @param  list<array<string, mixed>>  $conflicts
     */
    public function __construct(
        private readonly array $conflicts,
        private readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            'conflicts' => $this->conflicts,
        ], 422);
    }
}
