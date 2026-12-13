<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AcademicYear;
use Illuminate\Database\Seeder;

class AcademicYearSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['2024-2025', '2025-2026', '2026-2027', '2027-2028'] as $year) {
            [$start, $end] = explode('-', $year);

            AcademicYear::query()->firstOrCreate(
                ['year' => $year],
                [
                    'starts_on' => $start.'-09-01',
                    'ends_on' => $end.'-08-31',
                ],
            );
        }
    }
}
