<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A diary that cannot be used by the request, with a stable machine-readable
 * code. Missing and out-of-scope diaries deliberately share one response so
 * ids cannot be enumerated (093).
 */
final class DiaryAccessException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
        ], 403);
    }
}
