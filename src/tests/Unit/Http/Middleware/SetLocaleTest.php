<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SetLocaleTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function headerCases(): array
    {
        return [
            'russian' => [['HTTP_ACCEPT_LANGUAGE' => 'ru'], 'ru'],
            'kazakh' => [['HTTP_ACCEPT_LANGUAGE' => 'kk'], 'kk'],
            'english' => [['HTTP_ACCEPT_LANGUAGE' => 'en'], 'en'],
            'regional tag' => [['HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9'], 'en'],
            'kazakh regional tag' => [['HTTP_ACCEPT_LANGUAGE' => 'kk-KZ,kk;q=0.9,ru;q=0.8'], 'kk'],
            'unsupported' => [['HTTP_ACCEPT_LANGUAGE' => 'fr'], 'ru'],
            'legacy kz code is unsupported' => [['HTTP_ACCEPT_LANGUAGE' => 'kz-KZ,kz;q=0.9,ru;q=0.8'], 'ru'],
            'missing header' => [['HTTP_ACCEPT_LANGUAGE' => ''], 'ru'],
            'explicit locale wins' => [
                ['HTTP_X_LOCALE' => 'kk', 'HTTP_ACCEPT_LANGUAGE' => 'en'],
                'kk',
            ],
            'explicit unsupported locale falls back' => [
                ['HTTP_X_LOCALE' => 'de', 'HTTP_ACCEPT_LANGUAGE' => 'en'],
                'ru',
            ],
            'explicit legacy kz code falls back' => [
                ['HTTP_X_LOCALE' => 'kz', 'HTTP_ACCEPT_LANGUAGE' => 'en'],
                'ru',
            ],
        ];
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: array<string, mixed>, 2: string}>
     */
    public static function queryCases(): array
    {
        return [
            'query locale' => [[], ['locale' => 'kk'], 'kk'],
            'query locale wins over accept language' => [
                ['HTTP_ACCEPT_LANGUAGE' => 'en'],
                ['locale' => 'kk'],
                'kk',
            ],
            'explicit header wins over query' => [
                ['HTTP_X_LOCALE' => 'en', 'HTTP_ACCEPT_LANGUAGE' => 'ru'],
                ['locale' => 'kk'],
                'en',
            ],
            'unsupported explicit header does not fall through to query' => [
                ['HTTP_X_LOCALE' => 'de', 'HTTP_ACCEPT_LANGUAGE' => 'en'],
                ['locale' => 'kk'],
                'ru',
            ],
            'unsupported query does not fall through to accept language' => [
                ['HTTP_ACCEPT_LANGUAGE' => 'en'],
                ['locale' => 'fr'],
                'ru',
            ],
            'array in query falls back' => [
                ['HTTP_ACCEPT_LANGUAGE' => 'en'],
                ['locale' => ['kk', 'en']],
                'ru',
            ],
            'empty query falls through to accept language' => [
                ['HTTP_ACCEPT_LANGUAGE' => 'kk'],
                ['locale' => ''],
                'kk',
            ],
            'missing query falls through to accept language' => [
                ['HTTP_ACCEPT_LANGUAGE' => 'en'],
                [],
                'en',
            ],
        ];
    }

    /**
     * @param  array<string, string>  $server
     */
    #[DataProvider('headerCases')]
    public function test_it_resolves_the_locale_from_headers(array $server, string $expected): void
    {
        $request = Request::create('/api/v1/test', 'GET', [], [], [], $server);

        $this->assertSame($expected, SetLocale::resolve($request));
    }

    /**
     * @param  array<string, string>  $server
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('queryCases')]
    public function test_it_resolves_the_locale_from_the_query(array $server, array $query, string $expected): void
    {
        $request = Request::create('/api/v1/test', 'GET', $query, [], [], $server);

        $this->assertSame($expected, SetLocale::resolve($request));
    }

    public function test_query_locale_is_applied_before_the_request(): void
    {
        $request = Request::create('/api/v1/test', 'GET', ['locale' => 'kk'], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'en',
        ]);

        $response = (new SetLocale)->handle(
            $request,
            fn (): Response => response()->json(['locale' => App::getLocale()]),
        );

        $payload = json_decode((string) $response->getContent(), true);

        $this->assertSame('kk', $payload['locale']);
    }

    public function test_it_appends_accept_language_to_vary(): void
    {
        $request = Request::create('/api/v1/test', 'GET');

        $response = (new SetLocale)->handle(
            $request,
            fn (): Response => response()->json([])->header('Vary', 'Origin'),
        );

        $this->assertSame('Origin, Accept-Language', $response->headers->get('Vary'));
    }

    public function test_it_sets_the_locale_before_passing_the_request_on(): void
    {
        $request = Request::create('/api/v1/test', 'GET', [], [], [], [
            'HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9',
        ]);

        $response = (new SetLocale)->handle(
            $request,
            fn (): Response => response()->json([
                'locale' => App::getLocale(),
                'auth_failed' => __('auth.failed'),
                'next' => __('pagination.next'),
            ]),
        );

        $payload = json_decode((string) $response->getContent(), true);

        $this->assertSame('en', $payload['locale']);
        $this->assertSame('Invalid IIN or password.', $payload['auth_failed']);
        $this->assertSame('Next', $payload['next']);
    }
}
