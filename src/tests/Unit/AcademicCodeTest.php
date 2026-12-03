<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\AcademicCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AcademicCodeTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function codes(): array
    {
        return [
            'latin bachelor' => ['6B02113', '6B02113'],
            'cyrillic ve' => ['6В02113', '6B02113'],
            'cyrillic em' => ['7М01501', '7M01501'],
            'cyrillic de' => ['8Д06101', '8D06101'],
            'parentheses' => ['(6B02113)', '6B02113'],
            'spaces' => [' B 031 ', 'B031'],
        ];
    }

    #[DataProvider('codes')]
    public function test_normalize_returns_latin_uppercase_code(string $input, string $expected): void
    {
        $this->assertSame($expected, AcademicCode::normalize($input));
    }

    public function test_parse_extracts_code_and_name(): void
    {
        $this->assertSame(
            ['code' => '6B02113', 'name' => 'Дизайн интерьера'],
            AcademicCode::parse('(6B02113) Дизайн интерьера'),
        );
        $this->assertSame(
            ['code' => 'B031', 'name' => 'Мода, дизайн интерьера и промышленный дизайн'],
            AcademicCode::parse('(B031) Мода, дизайн интерьера и промышленный дизайн'),
        );
    }

    public function test_parse_keeps_separators_inside_the_code(): void
    {
        $this->assertSame(
            ['code' => '6B02113', 'name' => 'Дизайн интерьера'],
            AcademicCode::parse('6В 02113 Дизайн интерьера'),
        );
        $this->assertSame(['code' => 'B031', 'name' => null], AcademicCode::parse('B-031'));
    }

    public function test_parse_trims_name_artifacts(): void
    {
        $this->assertSame(
            ['code' => 'B031', 'name' => 'Дизайн'],
            AcademicCode::parse('B031; » Дизайн»'),
        );
    }

    public function test_parse_handles_code_only_and_empty_values(): void
    {
        $this->assertSame(['code' => 'B031', 'name' => null], AcademicCode::parse('B031'));
        $this->assertSame(['code' => '', 'name' => null], AcademicCode::parse('   '));
    }
}
