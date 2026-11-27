<?php

declare(strict_types=1);

namespace Tests\Feature\I18n;

use App\Models\Faculty;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_english_validation_messages_follow_accept_language(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->postJson('/api/v1/faculties', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name_ru.0', 'The name (ru) field is required.');
    }

    public function test_kazakh_validation_messages_follow_accept_language(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'kk')
            ->postJson('/api/v1/faculties', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name_ru.0', 'атауы (ru) өрісі толтырылуы керек.');
    }

    public function test_kazakh_regional_tag_uses_kazakh_messages(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'kk-KZ,kk;q=0.9,ru;q=0.8')
            ->postJson('/api/v1/faculties', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name_ru.0', 'атауы (ru) өрісі толтырылуы керек.');
    }

    public function test_legacy_kz_locale_falls_back_to_russian_validation(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'kz')
            ->postJson('/api/v1/faculties', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name_ru.0', 'Поле название (ru) обязательно.');
    }

    public function test_unsupported_locale_falls_back_to_russian_validation(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'fr')
            ->postJson('/api/v1/faculties', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name_ru.0', 'Поле название (ru) обязательно.');
    }

    public function test_explicit_locale_header_overrides_accept_language(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('X-Locale', 'kk')
            ->withHeader('Accept-Language', 'en')
            ->postJson('/api/v1/faculties', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name_ru.0', 'атауы (ru) өрісі толтырылуы керек.');
    }

    public function test_query_locale_localizes_reference_names(): void
    {
        Faculty::factory()->create([
            'name_ru' => 'Информатика',
            'name_kk' => 'Информатика (kk)',
            'name_en' => 'Informatics',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/faculties?locale=kk')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Информатика (kk)');
    }

    public function test_query_locale_localizes_validation_messages(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/faculties?locale=kk', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name_ru.0', 'атауы (ru) өрісі толтырылуы керек.');
    }

    public function test_query_locale_is_ignored_when_the_explicit_header_is_present(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('X-Locale', 'en')
            ->postJson('/api/v1/faculties?locale=kk', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name_ru.0', 'The name (ru) field is required.');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function permissionLabelCases(): array
    {
        return [
            'ru' => ['ru', 'Справочники', 'Просмотр справочников'],
            'kk' => ['kk', 'Анықтамалықтар', 'Анықтамалықтарды қарау'],
            'en' => ['en', 'Reference data', 'View reference data'],
        ];
    }

    #[DataProvider('permissionLabelCases')]
    public function test_permission_catalog_labels_follow_the_locale(
        string $locale,
        string $groupLabel,
        string $permissionLabel,
    ): void {
        $response = $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', $locale)
            ->getJson('/api/v1/permissions')
            ->assertOk();

        $reference = collect($response->json('data'))->firstWhere('key', 'reference');

        $this->assertSame($groupLabel, $reference['label']);
        $this->assertSame(
            $permissionLabel,
            collect($reference['permissions'])->firstWhere('name', 'reference.view')['label'],
        );
    }

    public function test_permission_catalog_labels_follow_the_query_locale(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/permissions?locale=kk')
            ->assertOk();

        $users = collect($response->json('data'))->firstWhere('key', 'users');

        $this->assertSame('Пайдаланушылар', $users['label']);
        $this->assertSame(
            'Барлық пайдаланушыларды қарау',
            collect($users['permissions'])->firstWhere('name', 'users.view_all')['label'],
        );
    }

    public function test_role_labels_are_localized(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'kk')
            ->getJson('/api/v1/roles')
            ->assertOk();

        $admin = collect($response->json('data'))->firstWhere('name', 'admin');

        $this->assertSame('Әкімші', $admin['label']);
    }

    public function test_user_role_labels_are_localized(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.role_labels.admin', 'Administrator');
    }

    public function test_reference_name_follows_the_locale(): void
    {
        Faculty::factory()->create([
            'name_ru' => 'Информатика',
            'name_kk' => 'Информатика (kk)',
            'name_en' => 'Informatics',
        ]);

        foreach ([
            ['en', 'Informatics'],
            ['kk', 'Информатика (kk)'],
            ['kk-KZ', 'Информатика (kk)'],
            ['ru', 'Информатика'],
            ['kz', 'Информатика'],
            ['fr', 'Информатика'],
        ] as [$locale, $expected]) {
            $this->actingAs($this->userWithRole('admin'))
                ->withHeader('Accept-Language', $locale)
                ->getJson('/api/v1/faculties')
                ->assertOk()
                ->assertJsonPath('data.0.name', $expected);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function ruleMessageCases(): array
    {
        return [
            'ru' => ['ru', 'Поле :attribute должно быть от :min до :max.', 'Поле :attribute должно быть датой не раньше :date.'],
            'kk' => ['kk', ':attribute өрісі :min мен :max аралығында болуы керек.', ':attribute өрісі :date-ден бұрын болмауы керек.'],
            'en' => ['en', 'The :attribute field must be between :min and :max.', 'The :attribute field must be a date after or equal to :date.'],
        ];
    }

    #[DataProvider('ruleMessageCases')]
    public function test_validation_rules_used_by_the_app_are_localized(
        string $locale,
        string $between,
        string $after,
    ): void {
        App::setLocale($locale);

        $this->assertSame($between, __('validation.between.numeric'));
        $this->assertSame($after, __('validation.after_or_equal'));
    }

    public function test_name_kk_validation_attribute_is_localized(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'kk')
            ->postJson('/api/v1/faculties', [
                'name_ru' => 'Экономика',
                'name_kk' => 123,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.name_kk.0', 'атауы (kk) өрісі жол болуы керек.');
    }

    public function test_reference_name_falls_back_to_russian(): void
    {
        Faculty::factory()->create(['name_ru' => 'Экономика']);

        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/v1/faculties')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Экономика');
    }
}
