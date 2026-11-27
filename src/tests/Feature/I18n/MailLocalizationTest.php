<?php

declare(strict_types=1);

namespace Tests\Feature\I18n;

use App\Mail\SetPasswordMail;
use App\Models\User;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MailLocalizationTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function subjectCases(): array
    {
        return [
            'ru' => ['ru', 'Практика: установка пароля'],
            'kk' => ['kk', 'Тәжірибе: құпия сөзді орнату'],
            'en' => ['en', 'Practice: set your password'],
        ];
    }

    #[DataProvider('subjectCases')]
    public function test_set_password_subject_follows_the_locale(string $locale, string $subject): void
    {
        App::setLocale($locale);

        $mail = new SetPasswordMail(
            User::factory()->make(),
            'https://example.test/set-password/token',
            now()->addDay(),
        );

        $this->assertSame($subject, $mail->envelope()->subject);
    }

    public function test_set_password_body_uses_the_current_locale(): void
    {
        App::setLocale('kk');

        $mail = new SetPasswordMail(
            User::factory()->make(['last_name' => 'E2E', 'first_name' => 'Студент']),
            'https://example.test/set-password/token',
            now()->addDay(),
        );

        $html = $mail->render();

        $this->assertStringContainsString('lang="kk"', $html);
        $this->assertStringContainsString('Құпия сөзді орнату', $html);
        $this->assertStringContainsString('Сәлеметсіз бе, E2E Студент.', $html);
    }
}
