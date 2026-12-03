<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\Order;
use App\Models\ProgramGroup;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'DemoPassword123!';

    protected function setUp(): void
    {
        parent::setUp();

        config(['demo.password' => self::PASSWORD]);
    }

    public function test_demo_seeder_creates_the_local_cast_and_data(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(9, User::query()->where('iin', 'like', '9900000000%')->count());

        $admin = User::query()->where('iin', '990000000001')->firstOrFail();
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password));

        $student = User::query()->where('iin', '990000000007')->firstOrFail();
        $this->assertTrue($student->hasRole('student'));
        $this->assertSame(2, $student->course);
        $this->assertNotNull($student->group_id);
        $this->assertNotNull($student->program_id);
        $this->assertNotNull($student->program_group_id);
        $this->assertSame(
            $student->program->program_group_id,
            $student->program_group_id,
        );

        $multi = User::query()->where('iin', '990000000009')->firstOrFail();
        $this->assertSame(
            ['department_head', 'teacher'],
            $multi->getRoleNames()->sort()->values()->all(),
        );

        $this->assertDatabaseHas('orders', ['number' => 'DEMO-1']);
        $this->assertSame(2, Assignment::query()->count());
        $this->assertSame(2, Diary::query()->count());

        $external = User::query()->where('iin', '990000000006')->firstOrFail();
        $this->assertTrue(
            DiaryReviewer::query()->where('user_id', $external->id)->exists(),
        );
    }

    public function test_demo_seeder_is_idempotent(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(9, User::query()->where('iin', 'like', '9900000000%')->count());
        $this->assertSame(2, Assignment::query()->count());
        $this->assertSame(2, Diary::query()->count());
        $this->assertSame(1, Order::query()->where('number', 'DEMO-1')->count());
        $this->assertSame(2, ProgramGroup::query()->where('code', 'like', 'DEMO-%')->count());
    }

    public function test_demo_seeder_requires_a_password(): void
    {
        config(['demo.password' => null]);

        $this->seed(DemoSeeder::class);

        $this->assertSame(0, User::query()->where('iin', 'like', '9900000000%')->count());
    }
}
