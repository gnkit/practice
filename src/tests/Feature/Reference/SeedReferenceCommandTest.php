<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\AcademicYear;
use App\Models\PracticeType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeedReferenceCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_missing_years_and_types_idempotently_without_overwriting_edits(): void
    {
        $this->artisan('practice:seed-reference')->assertSuccessful();
        $this->artisan('practice:seed-reference')->assertSuccessful();

        $this->assertDatabaseCount('academic_years', 4);
        $this->assertDatabaseCount('practice_types', 5);

        $type = PracticeType::query()->where('code', 'study')->firstOrFail();
        $type->update(['name_ru' => 'Изменённое название']);

        $this->artisan('practice:seed-reference')->assertSuccessful();

        $this->assertSame('Изменённое название', $type->fresh()->name_ru);
        $this->assertSame(4, AcademicYear::query()->count());
    }
}
