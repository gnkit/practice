<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the request locale from the SPA's explicit X-Locale header, the
 * `?locale=` query parameter or the standard Accept-Language header, in that
 * order. Only ru/kk/en are supported; everything else (including the legacy
 * `kz` code or an array in the query string) falls back to ru.
 */
final class SetLocale
{
    public const SUPPORTED = ['ru', 'kk', 'en'];

    public const DEFAULT = 'ru';

    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(self::resolve($request));

        $response = $next($request);

        // Locale-dependent API responses must not be served from a cache that
        // ignores the header they were rendered with.
        $vary = array_filter(array_map(
            'trim',
            explode(',', (string) $response->headers->get('Vary', '')),
        ));

        if (! in_array('Accept-Language', $vary, true)) {
            $vary[] = 'Accept-Language';
        }

        $response->headers->set('Vary', implode(', ', $vary));

        return $response;
    }

    public static function resolve(Request $request): string
    {
        foreach ([
            $request->header('X-Locale'),
            $request->query('locale'),
            $request->header('Accept-Language'),
        ] as $source) {
            $locale = self::fromSource($source);

            if ($locale !== null) {
                return $locale;
            }
        }

        return self::DEFAULT;
    }

    private static function fromSource(mixed $source): ?string
    {
        if ($source === null || $source === '') {
            return null;
        }

        // An array (?locale[]=...) is a present but invalid source: do not
        // fall through to the next one, just use the default locale.
        if (! is_string($source)) {
            return self::DEFAULT;
        }

        $locale = strtolower(substr(trim($source), 0, 2));

        return in_array($locale, self::SUPPORTED, true) ? $locale : self::DEFAULT;
    }
}
