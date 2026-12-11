<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Diary;
use App\Models\DiaryWeek;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

final class LoadFixtureCommandTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->userWithRole('admin');
    }

    public function test_it_creates_the_requested_number_of_diaries_and_weeks(): void
    {
        $this->assertSame(0, Artisan::call('practice:load-fixture', [
            '--diaries' => 3,
            '--weeks' => 2,
            '--force' => true,
        ]));

        $this->assertSame(3, Diary::query()->count());
        $this->assertSame(6, DiaryWeek::query()->count());
    }

    public function test_it_refuses_to_write_without_force(): void
    {
        $this->assertSame(1, Artisan::call('practice:load-fixture', [
            '--diaries' => 3,
            '--weeks' => 2,
        ]));

        $this->assertSame(0, Diary::query()->count());
    }
}
