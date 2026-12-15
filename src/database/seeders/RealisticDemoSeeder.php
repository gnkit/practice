<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\OrderType;
use App\Enums\UserStatus;
use App\Models\Assignment;
use App\Models\Department;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\DiaryWeek;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderSection;
use App\Models\Program;
use App\Models\ProgramGroup;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use App\Services\Orders\OrderCompositionService;
use App\Services\Orders\OrderDocumentService;
use App\Services\Orders\OrderService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Realistic local demo dataset (2026-2027 academic year) on top of the stable
 * DemoSeeder cast (which stays the E2E login fixture). All people, faculties,
 * programmes, organisations, addresses and order numbers are fictional and
 * anonymized; IIN/BIN are synthetic 990000... numbers and emails use the
 * reserved demo.local domain.
 *
 * - two demo faculties, five demo departments, five demo programmes, six
 *   demo academic groups (78 fictional students) and 14 demo teachers;
 * - ten fictional institutions (two without a contract so warnings show);
 * - four orders: a past signed №301 fully checked/graded, a current signed
 *   №302 (overdue weeks for laggards), a signed №303 of the second faculty,
 *   and a future draft ready for the group-block editor and signing;
 * - assignments, diaries, weeks and reviewer grades for every signed row.
 *
 * Every row is created through the domain services, so spec 123 (required
 * place/tutor) and 124 (one student once per order) hold by construction.
 * Requires a fresh database and DEMO_PASSWORD; not idempotent by design
 * (re-running on a non-fresh database is refused).
 *
 * Run: php artisan db:seed --class=RealisticDemoSeeder
 */
final class RealisticDemoSeeder extends Seeder
{
    private const IIN_STUDENT_BASE = 990000020000;

    private const IIN_TEACHER_BASE = 990000030000;

    private const IIN_STAFF_BASE = 990000002000;

    private string $password = '';

    private CarbonImmutable $today;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('RealisticDemoSeeder is allowed only in local/testing.');

            return;
        }

        $this->password = (string) config('demo.password', '');

        if ($this->password === '') {
            $this->command?->warn('Set DEMO_PASSWORD in .env to seed demo data.');

            return;
        }

        if (User::query()->where('iin', (string) (self::IIN_STUDENT_BASE + 1))->exists()) {
            $this->command?->error('Realistic demo data already present. Run migrate:fresh --seed first.');

            return;
        }

        if (Order::query()->whereIn('number', ['301', '302', '303'])->exists()) {
            $this->command?->error(
                'Demo order numbers 301/302/303 already exist. Run migrate:fresh --seed first.',
            );

            return;
        }

        if (User::query()->where('iin', '990000000005')->doesntExist()) {
            $this->call(DemoSeeder::class);
        }

        $this->today = CarbonImmutable::today();

        $admin = User::query()->where('iin', '990000000001')->firstOrFail();

        $facultyA = $this->faculty(
            'Демо факультеті: дене тәрбиесі және спорт',
            'Демо факультеті: дене тәрбиесі және спорт',
        );
        $facultyB = $this->faculty(
            'Демо факультеті: педагогика және психология',
            'Демо факультеті: педагогика және психология',
        );

        $departmentA1 = $this->department($facultyA, 'Демо кафедра: спорт пәндерінің әдістемесі');
        $departmentA2 = $this->department($facultyA, 'Демо кафедра: дене тәрбиесі теориясы');
        $departmentA3 = $this->department($facultyA, 'Демо кафедра: әскери дайындық');
        $departmentB1 = $this->department($facultyB, 'Демо кафедра: педагогика');
        $departmentB2 = $this->department($facultyB, 'Демо кафедра: психология');

        $programA1 = $this->program($departmentA1, '6B09901', 'Демо-бағдарлама: спорт педагогикасы');
        $programA2 = $this->program($departmentA2, '6B09902', 'Демо-бағдарлама: дене тәрбиесі');
        $programA3 = $this->program($departmentA2, '6B09903', 'Демо-бағдарлама: спорттық дайындық');
        $programB1 = $this->program($departmentB1, '6B08901', 'Демо-бағдарлама: мектепке дейінгі білім');
        $programB2 = $this->program($departmentB2, '6B08902', 'Демо-бағдарлама: педагогика және психология');

        $groupA1 = $this->group($programA1, '6B09901-25/1', 1);
        $groupA2 = $this->group($programA2, '6B09902-25/1', 1);
        $groupA3 = $this->group($programA3, '6B09903-25/1', 1);
        $groupB1 = $this->group($programB1, '6B08901-25/1', 2);
        $groupB2 = $this->group($programB2, '6B08902-25/1', 2);
        $groupB3 = $this->group($programB2, '6B08902-25/2', 3);

        $studentsA1 = $this->students($groupA1, 14, self::IIN_STUDENT_BASE + 1);
        $studentsA2 = $this->students($groupA2, 14, self::IIN_STUDENT_BASE + 101);
        $studentsA3 = $this->students($groupA3, 14, self::IIN_STUDENT_BASE + 201);
        $studentsB1 = $this->students($groupB1, 12, self::IIN_STUDENT_BASE + 301);
        $studentsB2 = $this->students($groupB2, 12, self::IIN_STUDENT_BASE + 401);
        $studentsB3 = $this->students($groupB3, 12, self::IIN_STUDENT_BASE + 501);

        $teachersA1 = $this->teachers($facultyA, $departmentA1, 4, self::IIN_TEACHER_BASE + 1);
        $teachersA2 = $this->teachers($facultyA, $departmentA2, 4, self::IIN_TEACHER_BASE + 101);
        $teachersA3 = $this->teachers($facultyA, $departmentA3, 3, self::IIN_TEACHER_BASE + 201);
        $teachersB1 = $this->teachers($facultyB, $departmentB1, 4, self::IIN_TEACHER_BASE + 301);
        $teachersB2 = $this->teachers($facultyB, $departmentB2, 3, self::IIN_TEACHER_BASE + 401);

        // Realistic staff carry their own placement: the DemoSeeder cast
        // stays in the demo faculty and must not author these orders, or its
        // DataScope would hide them.
        $staffA = $this->staff($facultyA, $departmentA1, self::IIN_STAFF_BASE, 'Демо Сотрудник 001');
        $staffB = $this->staff($facultyB, $departmentB1, self::IIN_STAFF_BASE + 1, 'Демо Сотрудник 002');

        $externals = $this->externals();

        $institutions = $this->institutions();

        $orders = app(OrderService::class);
        $composition = app(OrderCompositionService::class);
        $documents = app(OrderDocumentService::class);
        $assignments = app(AssignmentService::class);

        // Tutors stay inside their own faculty: a faculty-B teacher must not
        // supervise a faculty-A group (and vice versa).
        $reviewersA = [...$teachersA1, ...$teachersA2, ...$teachersA3];
        $reviewersB = [...$teachersB1, ...$teachersB2];

        $past = $this->createOrder(
            $orders,
            $composition,
            $admin,
            [
                'faculty_id' => $facultyA->id,
                'department_id' => $departmentA1->id,
                'academic_year' => '2025-2026',
                'semester' => 2,
                'locale' => 'kk',
                'title' => "Демо факультетінің 1 курс\nстуденттерін оқу практикасына\nжіберу туралы",
                'preamble' => $this->preamble(),
                'basis' => 'Негіздеме: Демо факультетінің отырысының шешімі (2025 жылғы 14 қарашадағы № 4 хаттама).',
                'signatory_label' => 'Демо ректор          А. Демесов',
            ],
            [
                [
                    'number_label' => '1',
                    'body' => '2025-2026 оқу жылында Демо факультетінің білім беру бағдарламаларында оқитын төмендегі 1 курс студенттерінің оқу практикалары 2026 жылғы 19 қаңтардан 2026 жылғы 1 мамыр аралығына ұйымдастырылсын және көрсетілген демо мекемелерге жіберіліп, жауапты демо оқытушылар жетекші ретінде тағайындалсын:',
                    'starts_on' => '2026-01-19',
                    'ends_on' => '2026-05-01',
                    'groups' => [
                        $this->groupSpec($groupA1, '6B09901-25/1 демо тобы', $studentsA1, 3, $institutions, $reviewersA),
                        $this->groupSpec($groupA2, '6B09902-25/1 демо тобы', $studentsA2, 3, $institutions, $reviewersA),
                        $this->groupSpec($groupA3, '6B09903-25/1 демо тобы', $studentsA3, 3, $institutions, $reviewersA),
                    ],
                ],
                [
                    'number_label' => '2',
                    'body' => 'Оқу практикаларының жалпы жетекшілігі және оны ұйымдастыру төмендегі демо кафедра меңгерушілеріне жүктелсін: Демо Меңгеруші 1, Демо Меңгеруші 2, Демо Меңгеруші 3.',
                    'starts_on' => '2026-01-19',
                    'ends_on' => '2026-05-01',
                    'groups' => [],
                ],
                [
                    'number_label' => '3',
                    'body' => 'Кафедра меңгерушілері нұсқаулық және қорытынды конференцияларын өткізіп, практика соңынан қорытынды есеп беру құжаттарын практика өткеннен кейін 10 (он) жұмыс күні ішінде «Демо карьера орталығына» тапсырсын.',
                    'starts_on' => '2026-01-19',
                    'ends_on' => '2026-05-01',
                    'groups' => [],
                ],
                [
                    'number_label' => '4',
                    'body' => 'Бұйрықтың орындалуын қадағалау «Демо карьера орталығының» басшысы Демо Орталық басшысына жүктелсін.',
                    'starts_on' => '2026-01-19',
                    'ends_on' => '2026-05-01',
                    'groups' => [],
                ],
            ],
        );
        $past->forceFill(['author_id' => $staffA->id])->save();
        $orders->sign($past, ['number' => '301', 'registered_at' => '2025-12-19'], $admin);

        $currentFrom = $this->today->subDays(90)->toDateString();
        $currentTo = $this->today->addDays(10)->toDateString();

        $current = $this->createOrder(
            $orders,
            $composition,
            $admin,
            [
                'faculty_id' => $facultyA->id,
                'department_id' => $departmentA1->id,
                'academic_year' => $this->academicYear($this->today),
                'semester' => 1,
                'locale' => 'kk',
                'title' => "Демо факультетінің 1 курс\nстуденттерінің оқу практикасын\nұйымдастыру туралы",
                'preamble' => $this->preamble(),
                'basis' => 'Негіздеме: Демо кафедрасының отырысының шешімі және демо практика шарттары.',
                'signatory_label' => 'Демо ректор          А. Демесов',
            ],
            [
                [
                    'number_label' => '1',
                    'body' => '2026-2027 оқу жылының 1 семестрінде төмендегі 1 курс студенттерінің оқу практикасы ұйымдастырылсын:',
                    'starts_on' => $currentFrom,
                    'ends_on' => $currentTo,
                    'groups' => [
                        $this->groupSpec($groupA1, '6B09901-25/1 демо тобы', $studentsA1, 2, $institutions, $reviewersA),
                        $this->groupSpec($groupA2, '6B09902-25/1 демо тобы', $studentsA2, 2, $institutions, $reviewersA),
                    ],
                ],
                [
                    'number_label' => '2',
                    'body' => 'Практика басшыларына студенттердің күнделіктерін мерзімінде тексеру және қорытынды баға қою тапсырылсын.',
                    'starts_on' => $currentFrom,
                    'ends_on' => $currentTo,
                    'groups' => [],
                ],
            ],
        );
        $current->forceFill(['author_id' => $staffA->id])->save();
        $orders->sign($current, [
            'number' => '302',
            'registered_at' => $this->today->subDays(100)->toDateString(),
        ], $admin);

        $secondFrom = $this->today->subDays(45)->toDateString();
        $secondTo = $this->today->addDays(30)->toDateString();

        $second = $this->createOrder(
            $orders,
            $composition,
            $admin,
            [
                'faculty_id' => $facultyB->id,
                'department_id' => $departmentB1->id,
                'academic_year' => $this->academicYear($this->today),
                'semester' => 1,
                'locale' => 'kk',
                'title' => "Демо факультетінің 2-4 курс\nстуденттерінің педагогикалық\nпрактикасын ұйымдастыру туралы",
                'preamble' => $this->preamble(),
                'basis' => 'Негіздеме: Демо факультетінің отырысының шешімі және демо мектеп шарттары.',
                'signatory_label' => 'Демо проректор          Б. Демесов',
            ],
            [
                [
                    'number_label' => '1',
                    'body' => '2026-2027 оқу жылының 1 семестрінде төмендегі студенттердің педагогикалық практикасы мектептерде ұйымдастырылсын:',
                    'starts_on' => $secondFrom,
                    'ends_on' => $secondTo,
                    'groups' => [
                        $this->groupSpec($groupB1, '6B08901-25/1 демо тобы', $studentsB1, 2, $institutions, $reviewersB),
                        $this->groupSpec($groupB2, '6B08902-25/1 демо тобы', $studentsB2, 2, $institutions, $reviewersB),
                    ],
                ],
                [
                    'number_label' => '2',
                    'body' => 'Бұйрықтың орындалуын бақылау практика бойынша жауапты кафедра меңгерушісіне жүктелсін.',
                    'starts_on' => $secondFrom,
                    'ends_on' => $secondTo,
                    'groups' => [],
                ],
            ],
        );
        $second->forceFill(['author_id' => $staffB->id])->save();
        $orders->sign($second, [
            'number' => '303',
            'registered_at' => $this->today->subDays(60)->toDateString(),
        ], $admin);

        $draft = $this->createOrder(
            $orders,
            $composition,
            $admin,
            [
                'faculty_id' => $facultyA->id,
                'department_id' => $departmentA2->id,
                'academic_year' => $this->academicYear($this->today->addDays(90)),
                'semester' => 2,
                'locale' => 'kk',
                'title' => "Демо факультетінің студенттерін\nоқу практикасына жіберу туралы",
                'preamble' => $this->preamble(),
                'basis' => 'Негіздеме: демо практика бағдарламасы және демо шарттар.',
                'signatory_label' => 'Демо ректор          А. Демесов',
            ],
            [
                [
                    'number_label' => '1',
                    'body' => 'Төмендегі студенттердің оқу практикасы 2027 жылғы қаңтардан сәуір айына дейін демо түрде ұйымдастырылсын:',
                    'starts_on' => $this->today->addDays(30)->toDateString(),
                    'ends_on' => $this->today->addDays(120)->toDateString(),
                    'groups' => [
                        $this->groupSpec($groupA3, '6B09903-25/1 демо тобы', $studentsA3, 2, $institutions, $reviewersA),
                    ],
                ],
                [
                    'number_label' => '2',
                    'body' => 'Практиканың жалпы жетекшілігі кафедра меңгерушісіне жүктелсін.',
                    'starts_on' => $this->today->addDays(30)->toDateString(),
                    'ends_on' => $this->today->addDays(120)->toDateString(),
                    'groups' => [],
                ],
            ],
        );
        $draft->forceFill(['author_id' => $staffA->id])->save();

        foreach ([$past, $current, $second, $draft] as $order) {
            try {
                $documents->generateNow($order);
            } catch (Throwable $exception) {
                $this->command?->warn("Document generation failed for order {$order->id}: {$exception->getMessage()}");
            }
        }

        $created = [];

        foreach ([$past, $current, $second] as $order) {
            $created = [...$created, ...$this->createAssignments($order, $assignments, $admin)];
        }

        $this->dressDiaries($created, $externals);

        $this->command?->info(sprintf(
            'Realistic demo ready: %d students, %d teachers, %d institutions, %d orders, %d assignments/diaries. '
            .'IIN 990000002000 (staff A) / 990000002001 (staff B), password DEMO_PASSWORD.',
            User::query()->where('iin', 'like', '99000002%')->count(),
            User::query()->where('iin', 'like', '99000003%')->count(),
            Institution::query()->count(),
            Order::query()->count(),
            Assignment::query()->count(),
        ));
    }

    private function faculty(string $nameRu, string $nameKk): Faculty
    {
        /** @var Faculty $faculty */
        $faculty = Faculty::query()->firstOrCreate(
            ['name_ru' => $nameRu],
            ['name_kk' => $nameKk],
        );

        $faculty->forceFill(['name_kk' => $nameKk])->save();

        return $faculty;
    }

    private function department(Faculty $faculty, string $name): Department
    {
        /** @var Department $department */
        $department = Department::query()->firstOrCreate(
            ['faculty_id' => $faculty->id, 'name_ru' => $name],
            ['name_kk' => $name],
        );

        return $department;
    }

    private function program(Department $department, string $code, string $name): Program
    {
        /** @var ProgramGroup $programGroup */
        $programGroup = ProgramGroup::query()->firstOrCreate(
            ['code' => $this->programGroupCode($code)],
            [
                'department_id' => $department->id,
                'name_ru' => $name,
                'name_kk' => $name,
            ],
        );

        /** @var Program $program */
        $program = Program::query()->updateOrCreate(
            ['code' => $code],
            [
                'department_id' => $department->id,
                'program_group_id' => $programGroup->id,
                'name_ru' => $name,
                'name_kk' => $name,
            ],
        );

        return $program;
    }

    private function programGroupCode(string $programCode): string
    {
        // 6B09901 -> B099 (demo group-of-programmes code) for display grouping.
        return 'B'.substr($programCode, 3, 3);
    }

    private function group(Program $program, string $code, int $course): Group
    {
        /** @var Group $group */
        $group = Group::query()->firstOrCreate(
            ['code' => $code],
            [
                'program_id' => $program->id,
                'name_ru' => $code,
                'name_kk' => $code,
                'course' => $course,
                'language' => 'kk',
            ],
        );

        return $group;
    }

    /**
     * @return list<User>
     */
    private function students(Group $group, int $count, int $iinStart): array
    {
        $students = [];

        for ($i = 0; $i < $count; $i++) {
            $number = $iinStart + $i - self::IIN_STUDENT_BASE;
            $fullName = sprintf('Демо Студент %03d', $number);
            $iin = (string) ($iinStart + $i);

            /** @var User $student */
            $student = User::query()->updateOrCreate(
                ['iin' => $iin],
                [
                    'name' => $fullName,
                    'last_name' => 'Демо',
                    'first_name' => sprintf('Студент %03d', $number),
                    'middle_name' => null,
                    'email' => 'student'.$iin.'@demo.local',
                    'password' => $this->password,
                    'status' => UserStatus::Active,
                    'auth_provider' => 'local',
                    'must_change_password' => false,
                    'faculty_id' => $group->program->department->faculty_id,
                    'department_id' => $group->program->department_id,
                    'program_id' => $group->program_id,
                    'program_group_id' => $group->program->program_group_id,
                    'group_id' => $group->id,
                    'course' => $group->course,
                ],
            );
            $student->syncRoles(['student']);
            $students[] = $student;
        }

        return $students;
    }

    /**
     * @return list<User>
     */
    private function teachers(Faculty $faculty, Department $department, int $count, int $iinStart): array
    {
        $positions = ['Аға оқытушы', 'Оқытушы', 'Доцент', 'Профессор'];
        $degrees = ['PhD', 'магистр', 'п.ғ.к.', 'ф.ғ.к.'];
        $titles = ['Ассоциированный профессор', 'Доцент', 'Аға оқытушы', 'Профессор'];

        $teachers = [];

        for ($i = 0; $i < $count; $i++) {
            $number = $iinStart + $i - self::IIN_TEACHER_BASE;
            $fullName = sprintf('Демо Преподаватель %03d', $number);
            $iin = (string) ($iinStart + $i);
            $position = $positions[($iinStart + $i) % count($positions)];

            /** @var User $teacher */
            $teacher = User::query()->updateOrCreate(
                ['iin' => $iin],
                [
                    'name' => $fullName,
                    'last_name' => 'Демо',
                    'first_name' => sprintf('Преподаватель %03d', $number),
                    'middle_name' => null,
                    'email' => 'teacher'.$iin.'@demo.local',
                    'password' => $this->password,
                    'status' => UserStatus::Active,
                    'auth_provider' => 'local',
                    'must_change_password' => false,
                    'faculty_id' => $faculty->id,
                    'department_id' => $department->id,
                    'position' => $position,
                    'degree' => $degrees[($iinStart + $i) % count($degrees)],
                    'academic_title' => $titles[($iinStart + $i) % count($titles)],
                ],
            );
            $teacher->syncRoles(['teacher']);
            $teachers[] = $teacher;
        }

        return $teachers;
    }

    private function staff(
        Faculty $faculty,
        Department $department,
        int $iin,
        string $name,
    ): User {
        $parts = preg_split('/\s+/u', $name) ?: [];
        $surname = $parts[0] ?? $name;
        $first = $parts[1] ?? '';
        $middle = $parts[2] ?? '';

        /** @var User $staff */
        $staff = User::query()->updateOrCreate(
            ['iin' => (string) $iin],
            [
                'name' => $name,
                'last_name' => $surname,
                'first_name' => $first,
                'middle_name' => $middle,
                'email' => 'staff'.$iin.'@demo.local',
                'password' => $this->password,
                'status' => UserStatus::Active,
                'auth_provider' => 'local',
                'must_change_password' => false,
                'faculty_id' => $faculty->id,
                'department_id' => $department->id,
                'position' => 'Маман',
            ],
        );
        $staff->syncRoles(['department_staff']);

        return $staff;
    }

    /**
     * @return list<User>
     */
    private function externals(): array
    {
        $names = [
            'Демо Внешний 001',
            'Демо Внешний 002',
        ];

        $externals = [];

        foreach ($names as $index => $name) {
            $iin = (string) (self::IIN_STAFF_BASE + 100 + $index);
            $parts = explode(' ', $name);
            $surname = $parts[0] ?? $name;
            $first = $parts[1] ?? '';
            $patronymic = $parts[2] ?? '';

            /** @var User $external */
            $external = User::query()->updateOrCreate(
                ['iin' => $iin],
                [
                    'name' => $name,
                    'last_name' => $surname,
                    'first_name' => $first,
                    'middle_name' => $patronymic,
                    'email' => 'external'.$iin.'@demo.local',
                    'password' => $this->password,
                    'status' => UserStatus::Active,
                    'auth_provider' => 'local',
                    'must_change_password' => false,
                    'position' => 'Мұғалім',
                ],
            );
            $external->syncRoles(['external_reviewer']);
            $externals[] = $external;
        }

        return $externals;
    }

    /**
     * @return list<Institution>
     */
    private function institutions(): array
    {
        $rows = [
            ['bin' => '990000003001', 'name' => 'Демо мектеп-гимназиясы № 1', 'address' => 'Демо қаласы, Демо көшесі, 1', 'contract_number' => 'DEMO-01/2026', 'quota' => 30],
            ['bin' => '990000003002', 'name' => 'Демо мектеп-гимназиясы № 2', 'address' => 'Демо қаласы, Демо көшесі, 2', 'contract_number' => 'DEMO-02/2026', 'quota' => 30],
            ['bin' => '990000003003', 'name' => 'Демо мектеп-гимназиясы № 3', 'address' => 'Демо қаласы, Демо көшесі, 3', 'contract_number' => 'DEMO-03/2026', 'quota' => 25],
            ['bin' => '990000003004', 'name' => 'Демо мектеп-гимназиясы № 4', 'address' => 'Демо қаласы, Демо көшесі, 4', 'contract_number' => 'DEMO-04/2026', 'quota' => 25],
            ['bin' => '990000003005', 'name' => 'Демо мектеп-гимназиясы № 5', 'address' => 'Демо қаласы, Демо көшесі, 5', 'contract_number' => 'DEMO-05/2026', 'quota' => 25],
            ['bin' => '990000003006', 'name' => 'Демо классикалық гимназия', 'address' => 'Демо қаласы, Демо көшесі, 6', 'contract_number' => 'DEMO-06/2026', 'quota' => 20],
            ['bin' => '990000003007', 'name' => 'Демо гимназия (шартсыз)', 'address' => 'Демо қаласы, Демо көшесі, 7', 'contract_number' => null, 'quota' => 20],
            ['bin' => '990000003008', 'name' => 'Демо мамандандырылған мектеп-лицейі', 'address' => 'Демо қаласы, Демо көшесі, 8', 'contract_number' => 'DEMO-07/2026', 'quota' => 15],
            ['bin' => '990000003009', 'name' => 'Демо университет зертханасы', 'address' => 'Демо қаласы, Демо көшесі, 9', 'contract_number' => 'DEMO-08/2026', 'quota' => 10],
            ['bin' => '990000003010', 'name' => 'Демо мектеп-лицейі № 10', 'address' => 'Демо қаласы, Демо көшесі, 10', 'contract_number' => null, 'quota' => 10],
        ];

        $institutions = [];

        foreach ($rows as $row) {
            /** @var Institution $institution */
            $institution = Institution::query()->updateOrCreate(
                ['bin' => $row['bin']],
                [
                    'name' => $row['name'],
                    'region' => 'Демо облысы',
                    'address' => $row['address'],
                    'contract_number' => $row['contract_number'],
                    'contract_starts_on' => $row['contract_number'] === null ? null : '2026-01-01',
                    'contract_ends_on' => $row['contract_number'] === null ? null : '2026-12-31',
                    'quota' => $row['quota'],
                ],
            );
            $institutions[] = $institution;
        }

        return $institutions;
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $sections
     */
    private function createOrder(
        OrderService $orders,
        OrderCompositionService $composition,
        User $actor,
        array $header,
        array $sections,
    ): Order {
        $order = $orders->create($header + ['type' => OrderType::Direction->value], $actor);

        foreach ($sections as $sectionData) {
            /** @var list<array<string, mixed>> $groups */
            $groups = isset($sectionData['groups']) && is_array($sectionData['groups'])
                ? $sectionData['groups']
                : [];
            unset($sectionData['groups']);

            $section = $composition->addSection($order, $sectionData, $actor);

            foreach ($groups as $groupData) {
                $composition->addGroup($order, $section, $groupData, $actor);
            }
        }

        return $order->fresh() ?? $order;
    }

    /**
     * @param  list<User>  $students
     * @param  list<Institution>  $institutions
     * @param  list<User>  $reviewers
     * @return array<string, mixed>
     */
    private function groupSpec(
        Group $group,
        string $label,
        array $students,
        int $blockCount,
        array $institutions,
        array $reviewers,
    ): array {
        $size = (int) ceil(count($students) / max(1, $blockCount));
        $chunks = array_chunk($students, max(1, $size));
        $blocks = [];

        foreach ($chunks as $index => $chunk) {
            $institution = $institutions[($group->id + $index) % count($institutions)];
            $tutor = $reviewers[($group->id + $index * 2) % count($reviewers)];

            $blocks[] = [
                'student_ids' => array_map(static fn (User $student): int => $student->id, $chunk),
                'institution_id' => $institution->id,
                'place_label' => $institution->name,
                'tutor_id' => $tutor->id,
                'supervisor_label' => $this->supervisorLabel($tutor),
            ];
        }

        return [
            'group_id' => $group->id,
            'group_label' => $label,
            'blocks' => $blocks,
        ];
    }

    private function supervisorLabel(User $tutor): string
    {
        $line = $tutor->full_name;

        return $tutor->degree === null ? $line : $line."\n".$tutor->degree.', '.$tutor->academic_title;
    }

    /**
     * @return list<Assignment>
     */
    private function createAssignments(Order $order, AssignmentService $assignments, User $actor): array
    {
        $created = [];

        /** @var list<OrderSection> $sections */
        $sections = $order->sections()
            ->with(['groups.students'])
            ->orderBy('sort_order')
            ->get()
            ->all();

        foreach ($sections as $section) {
            $startsOn = $section->starts_on?->toDateString();
            $endsOn = $section->ends_on?->toDateString();

            if ($startsOn === null || $endsOn === null) {
                continue;
            }

            /** @var list<OrderGroup> $groups */
            $groups = $section->groups()->with('students')->orderBy('sort_order')->get()->all();

            foreach ($groups as $group) {
                foreach ($group->students as $row) {
                    $exists = Assignment::query()
                        ->where('order_id', $order->id)
                        ->where('student_id', $row->student_id)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $created[] = $assignments->create([
                        'order_id' => $order->id,
                        'student_id' => $row->student_id,
                        'institution_id' => $row->institution_id,
                        'tutor_id' => $row->tutor_id,
                        'starts_on' => $startsOn,
                        'ends_on' => $endsOn,
                    ], $actor);
                }
            }
        }

        return $created;
    }

    /**
     * @param  list<Assignment>  $assignments
     * @param  list<User>  $externals
     */
    private function dressDiaries(array $assignments, array $externals): void
    {
        foreach ($assignments as $index => $assignment) {
            /** @var Diary|null $diary */
            $diary = $assignment->diary()->with('weeks')->first();

            if ($diary === null) {
                continue;
            }

            if ($diary->weeks->isEmpty()) {
                continue;
            }

            $ended = $diary->ends_on->lt($this->today);
            $reviewers = $diary->reviewers()->get();
            /** @var DiaryReviewer|null $tutorReviewer */
            $tutorReviewer = $reviewers->firstWhere('user_id', $assignment->tutor_id);

            if ($ended) {
                $this->dressEndedDiary($diary, $tutorReviewer, $externals, $index);
            } else {
                $this->dressOngoingDiary($diary, $index);
            }
        }
    }

    /**
     * @param  list<User>  $externals
     */
    private function dressEndedDiary(
        Diary $diary,
        ?DiaryReviewer $tutorReviewer,
        array $externals,
        int $index,
    ): void {
        /** @var list<DiaryWeek> $weeks */
        $weeks = $diary->weeks()->orderBy('number')->get()->all();
        $incomplete = $index % 7 === 6;
        $limit = $incomplete ? max(1, (int) floor(count($weeks) * 0.6)) : count($weeks);

        foreach ($weeks as $position => $week) {
            if ($position < $limit) {
                $this->setWeekStatus($week, 'checked');
            } else {
                $this->setWeekStatus($week, $position === $limit ? 'submitted' : 'draft');
            }
        }

        if ($incomplete || $tutorReviewer === null) {
            return;
        }

        $tutorGrade = 70 + ($index * 7) % 26;
        $this->setGrade($tutorReviewer, $tutorGrade);

        if ($index % 5 === 3) {
            // Checked but not graded yet.
            return;
        }

        $external = $externals[$index % count($externals)];
        /** @var DiaryReviewer $externalReviewer */
        $externalReviewer = DiaryReviewer::query()->firstOrCreate(
            ['diary_id' => $diary->id, 'user_id' => $external->id],
            ['grade' => null],
        );
        $externalGrade = 75 + ($index * 9) % 25;
        $this->setGrade($externalReviewer, $externalGrade);

        DB::table('diaries')->where('id', $diary->id)->update([
            'final_grade' => round(($tutorGrade + $externalGrade) / 2, 2),
            'updated_at' => now(),
        ]);
    }

    private function dressOngoingDiary(Diary $diary, int $index): void
    {
        /** @var list<DiaryWeek> $weeks */
        $weeks = $diary->weeks()->orderBy('number')->get()->all();
        $scenario = $index % 9;

        foreach ($weeks as $week) {
            if ($week->ends_on->gte($this->today)) {
                continue;
            }

            if ($scenario === 0) {
                // Laggard: all past weeks stay draft and become overdue.
                continue;
            }

            if ($scenario <= 4) {
                $this->setWeekStatus($week, 'checked');
            } else {
                $this->setWeekStatus($week, 'submitted');
            }
        }
    }

    private function setWeekStatus(DiaryWeek $week, string $status): void
    {
        $submittedAt = $week->ends_on->addDay()->setTime(18, 0);
        $checkedAt = $submittedAt->addDay()->setTime(10, 0);

        DB::table('diary_weeks')->where('id', $week->id)->update([
            'status' => $status,
            'student_comment' => $status === 'draft' ? null : 'Апталық практикалық жұмыс орындалды, есеп дайын.',
            'reviewer_comment' => $status === 'checked' ? 'Есеп қабылданды, ескертулер жоқ.' : null,
            'submitted_at' => $status === 'draft' ? null : $submittedAt,
            'checked_at' => $status === 'checked' ? $checkedAt : null,
            'updated_at' => now(),
        ]);
    }

    private function setGrade(DiaryReviewer $reviewer, int $grade): void
    {
        DB::table('diary_reviewers')->where('id', $reviewer->id)->update([
            'grade' => $grade,
            'updated_at' => now(),
        ]);
    }

    private function academicYear(CarbonImmutable $date): string
    {
        $year = $date->month >= 8 ? $date->year : $date->year - 1;

        return $year.'-'.($year + 1);
    }

    private function preamble(): string
    {
        return 'Демо университетінің жарғысына және «Демо білім алушылардың кәсіби практикасы туралы» демо ережеге сәйкес БҰЙЫРАМЫН:';
    }
}
