<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\AcademicYearSeeder;
use Database\Seeders\PracticeTypeSeeder;
use Illuminate\Console\Command;

/**
 * Idempotent production-safe seed of the university reference lists used by
 * the order header. Never overwrites values an administrator edited.
 */
final class SeedReferenceCommand extends Command
{
    protected $signature = 'practice:seed-reference';

    protected $description = 'Create missing academic years and practice types without overwriting edits';

    public function handle(): int
    {
        $this->call(AcademicYearSeeder::class);
        $this->call(PracticeTypeSeeder::class);

        $this->info('Reference lists seeded.');

        return self::SUCCESS;
    }
}
