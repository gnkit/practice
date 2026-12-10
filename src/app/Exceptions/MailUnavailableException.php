<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Email is an optional channel. When it is disabled or the account has no
 * address, an invitation is impossible but the account still has the shared
 * initial password; the API returns a stable 422 code.
 */
final class MailUnavailableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('messages.auth.mail_unavailable'));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'mail_unavailable',
        ], 422);
    }
}
