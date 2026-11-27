<?php

declare(strict_types=1);

namespace Tests\Feature\I18n;

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

final class MessageLocalizationTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function messageCases(): array
    {
        return [
            'ru' => [
                'ru',
                'Аккаунт не активирован. Введите одноразовый код.',
                'Неверный ИИН или пароль.',
                'Выберите файл.',
            ],
            'kk' => [
                'kk',
                'Аккаунт белсендірілмеген. Бір реттік кодты енгізіңіз.',
                'ЖСН немесе құпия сөз дұрыс емес.',
                'Файлды таңдаңыз.',
            ],
            'en' => [
                'en',
                'Account is not activated. Enter the one-time code.',
                'Invalid IIN or password.',
                'Choose a file.',
            ],
        ];
    }

    #[DataProvider('messageCases')]
    public function test_business_messages_follow_the_locale(
        string $locale,
        string $activation,
        string $credentials,
        string $fileRequired,
    ): void {
        App::setLocale($locale);

        $this->assertSame($activation, __('messages.auth.activation_required'));
        $this->assertSame($credentials, __('messages.auth.invalid_credentials'));
        $this->assertSame($fileRequired, __('messages.validation.import.file_required'));
    }

    #[DataProvider('messageCases')]
    public function test_login_error_follows_accept_language(
        string $locale,
        string $activation,
        string $credentials,
        string $fileRequired,
    ): void {
        $this->withHeader('Accept-Language', $locale)
            ->postJson('/api/v1/auth/login', [
                'iin' => '000000000000',
                'password' => 'wrong-password',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', $credentials);
    }

    #[DataProvider('messageCases')]
    public function test_form_request_message_follows_accept_language(
        string $locale,
        string $activation,
        string $credentials,
        string $fileRequired,
    ): void {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', $locale)
            ->postJson('/api/v1/imports/students', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.file.0', $fileRequired);
    }
}
