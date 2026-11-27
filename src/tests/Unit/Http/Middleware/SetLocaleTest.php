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
     * @param  array<string, string>  $server
     */
    #[DataProvider('headerCases')]
    public function test_it_resolves_the_locale_from_headers(array $server, string $expected): void
    {
        $request = Request::create('/api/v1/test', 'GET', [], [], [], $server);

        $this->assertSame($expected, SetLocale::resolve($request));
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
