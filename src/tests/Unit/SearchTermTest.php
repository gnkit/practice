<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\SearchTerm;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SearchTermTest extends TestCase
{
    public function test_terms_shorter_than_two_characters_are_ignored(): void
    {
        $this->assertNull(SearchTerm::pattern(' '));
        $this->assertNull(SearchTerm::pattern('И'));
        $this->assertNull(SearchTerm::pattern(''));
    }

    #[DataProvider('wildcards')]
    public function test_like_wildcards_are_escaped(string $term, string $escaped): void
    {
        $this->assertSame($escaped, SearchTerm::pattern($term));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function wildcards(): array
    {
        return [
            'percent' => ['%%', '%\\%\\%%'],
            'underscore' => ['__', '%\\_\\_%'],
            'backslash' => ['\\\\', '%\\\\\\\\%'],
            'mixed' => ['50%_off', '%50\\%\\_off%'],
        ];
    }
}
