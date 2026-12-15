<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\Assignment;
use App\Models\Department;
use App\Models\Diary;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\Program;
use App\Models\ProgramGroup;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use App\Services\Grades\DiaryReviewerService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Local demo cast: one user per role plus a small practice with an order,
 * assignment, diary, weeks and an external reviewer.
 *
 * The password comes from DEMO_PASSWORD and is never hardcoded. The seeder is
 * idempotent: IINs, order number and institution BIN are stable.
 */
final class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('DemoSeeder is allowed only in local/testing.');

            return;
        }

        $password = (string) config('demo.password', '');

        if ($password === '') {
            $this->command?->warn('Set DEMO_PASSWORD in .env to seed demo users.');

            return;
        }

        $this->call(RoleSeeder::class);

        [$facultyA, $departmentA, $groupA, $programA, $programGroupA] = $this->academicUnit(
            'Демо факультет А',
            'Демо кафедра А',
            'DEMO-A',
            2,
        );
        [$facultyB, $departmentB, $groupB, $programB, $programGroupB] = $this->academicUnit(
            'Демо факультет Б',
            'Демо кафедра Б',
            'DEMO-B',
            3,
        );

        $admin = $this->user('990000000001', 'Администратор', ['admin'], $password);
        $this->user('990000000002', 'Декан', ['dean'], $password, [
            'faculty_id' => $facultyA->id,
        ]);
        $this->user('990000000003', 'Завкафедрой', ['department_head'], $password, [
            'faculty_id' => $facultyA->id,
            'department_id' => $departmentA->id,
        ]);
        $this->user('990000000004', 'Сотрудник', ['department_staff'], $password, [
            'faculty_id' => $facultyA->id,
            'department_id' => $departmentA->id,
        ]);
        $teacher = $this->user('990000000005', 'Преподаватель', ['teacher'], $password, [
            'faculty_id' => $facultyA->id,
            'department_id' => $departmentA->id,
        ]);
        $external = $this->user('990000000006', 'Внешний', ['external_reviewer'], $password);
        $studentA = $this->user('990000000007', 'Студент А', ['student'], $password, [
            'faculty_id' => $facultyA->id,
            'department_id' => $departmentA->id,
            'program_id' => $programA->id,
            'program_group_id' => $programGroupA->id,
            'group_id' => $groupA->id,
            'course' => 2,
        ]);
        $studentB = $this->user('990000000008', 'Студент Б', ['student'], $password, [
            'faculty_id' => $facultyB->id,
            'department_id' => $departmentB->id,
            'program_id' => $programB->id,
            'program_group_id' => $programGroupB->id,
            'group_id' => $groupB->id,
            'course' => 3,
        ]);
        $this->user('990000000009', 'Совмещённый', ['teacher', 'department_head'], $password, [
            'faculty_id' => $facultyA->id,
            'department_id' => $departmentA->id,
        ]);

        $institution = Institution::query()->firstOrCreate(
            ['bin' => '990000000001'],
            ['name' => 'Демо организация', 'region' => 'Алматы', 'address' => 'ул. Демо, 1'],
        );

        // The external reviewer doubles as the school representative for the
        // demo diary; the institution must match the assignment institution.
        $external->forceFill(['institution_id' => $institution->id])->save();

        $order = Order::query()->firstOrCreate(['number' => 'DEMO-1']);

        $startsOn = CarbonImmutable::today()->subDays(14)->toDateString();
        $endsOn = CarbonImmutable::today()->addDays(21)->toDateString();

        if ($order->periods()->doesntExist()) {
            $order->periods()->create([
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ]);
        }

        $assignments = app(AssignmentService::class);
        $diaries = [];

        foreach ([$studentA, $studentB] as $student) {
            $exists = Assignment::query()
                ->where('order_id', $order->id)
                ->where('student_id', $student->id)
                ->exists();

            if ($exists) {
                continue;
            }

            $assignment = $assignments->create([
                'order_id' => $order->id,
                'student_id' => $student->id,
                'institution_id' => $institution->id,
                'tutor_id' => $teacher->id,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ], $admin);

            $diaries[$student->id] = $assignment->diary;
        }

        $diaryA = $diaries[$studentA->id]
            ?? Diary::query()
                ->whereHas('assignment', fn ($query) => $query->where('student_id', $studentA->id))
                ->first();

        if ($diaryA !== null && $diaryA->reviewers()->where('user_id', $external->id)->doesntExist()) {
            app(DiaryReviewerService::class)->add($diaryA, $external, $admin);
        }

        $this->command?->info(
            'Demo cast ready: IIN 990000000001–009 (admin, dean, head, staff, teacher, external, 2 students, multi). '
            .'Password: DEMO_PASSWORD from .env. Demo order: DEMO-1. '
            .'Realistic demo: php artisan db:seed --class=RealisticDemoSeeder (fresh database).',
        );
    }

    /**
     * @return array{0: Faculty, 1: Department, 2: Group, 3: Program, 4: ProgramGroup}
     */
    private function academicUnit(string $facultyName, string $departmentName, string $code, int $course): array
    {
        $faculty = Faculty::query()->firstOrCreate(['name_ru' => $facultyName]);

        $department = Department::query()->firstOrCreate([
            'faculty_id' => $faculty->id,
            'name_ru' => $departmentName,
        ]);

        $programGroup = ProgramGroup::query()->updateOrCreate(
            ['code' => $code.'-PG'],
            [
                'department_id' => $department->id,
                'name_ru' => $departmentName.' ГОП',
            ],
        );

        $program = Program::query()->updateOrCreate(
            ['code' => $code],
            [
                'department_id' => $department->id,
                'program_group_id' => $programGroup->id,
                'name_ru' => $departmentName.' программа',
            ],
        );

        $group = Group::query()->firstOrCreate(
            ['code' => $code.'-1'],
            [
                'program_id' => $program->id,
                'name_ru' => $code.'-1',
                'course' => $course,
                'language' => 'ru',
            ],
        );

        return [$faculty, $department, $group, $program, $programGroup];
    }

    /**
     * @param  list<string>  $roles
     * @param  array<string, mixed>  $placement
     */
    private function user(string $iin, string $firstName, array $roles, string $password, array $placement = []): User
    {
        $attributes = [
            'name' => 'Демо '.$firstName,
            'last_name' => 'Демо',
            'first_name' => $firstName,
            'email' => 'demo.'.$iin.'@example.test',
            'password' => $password,
            'status' => UserStatus::Active,
            'auth_provider' => 'local',
            'must_change_password' => false,
            ...$placement,
        ];

        $user = User::query()->firstOrCreate(['iin' => $iin], $attributes);

        if (! $user->wasRecentlyCreated) {
            $user->forceFill($attributes)->save();
        }

        $user->syncRoles($roles);

        return $user;
    }
}
