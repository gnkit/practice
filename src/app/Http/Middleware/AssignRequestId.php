<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Correlates an API call with its log lines, audit rows and the response.
 * A client-supplied id is accepted only when it is short and safe; anything
 * else is replaced so an attacker cannot inject control characters into logs.
 */
final class AssignRequestId
{
    public const CONTEXT_KEY = 'request_id';

    public const HEADER = 'X-Request-Id';

    private const PATTERN = '/^[A-Za-z0-9._:-]{8,64}$/';

    public function handle(Request $request, Closure $next): Response
    {
        $id = $this->resolve($request->headers->get(self::HEADER));

        Context::add(self::CONTEXT_KEY, $id);
        $request->attributes->set(self::CONTEXT_KEY, $id);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }

    private function resolve(?string $candidate): string
    {
        if ($candidate !== null && preg_match(self::PATTERN, $candidate) === 1) {
            return $candidate;
        }

        return Str::uuid()->toString();
    }
}
