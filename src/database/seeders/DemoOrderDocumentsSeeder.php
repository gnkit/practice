<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use App\Models\OrderSection;
use App\Models\PracticeType;
use App\Models\User;
use App\Services\Orders\OrderDocumentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Three preview-ready demo orders on top of the DemoSeeder cast:
 * a kk draft, a signed order in the #582 shape, and a two-section draft.
 * Generates DOCX/PDF through OrderDocumentService when Gotenberg is up;
 * failures are reported as warnings and never break seeding.
 *
 * Run: php artisan db:seed --class=DemoOrderDocumentsSeeder
 */
final class DemoOrderDocumentsSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('DemoOrderDocumentsSeeder is allowed only in local/testing.');

            return;
        }

        if (User::query()->where('iin', '990000000005')->doesntExist()) {
            $this->call(DemoSeeder::class);
        }

        // RealisticDemoSeeder uses the same №582 for its full order. Do not
        // delete and shrink that dataset with the small preview order.
        $existing582 = Order::query()->where('number', '582')->first();

        if ($existing582 !== null
            && OrderGroupStudent::query()
                ->whereHas('group.section', fn ($query) => $query->where('order_id', $existing582->id))
                ->count() > 10) {
            $this->command?->warn(
                '№582 already contains the realistic dataset; DemoOrderDocumentsSeeder skipped. '
                .'Run migrate:fresh --seed to switch back to the small preview set.',
            );

            return;
        }

        $teacher = User::query()->where('iin', '990000000005')->firstOrFail();
        $teacher->forceFill(['degree' => 'п.ғ.к.', 'academic_title' => 'Доцент', 'position' => 'Доцент'])->save();
        $teacherB = User::query()->where('iin', '990000000009')->firstOrFail();
        $teacherB->forceFill(['degree' => 'PhD', 'academic_title' => 'Ассоциированный профессор', 'position' => 'Ассоциированный профессор'])->save();
        $author = User::query()->where('iin', '990000000004')->firstOrFail();
        $facultyId = (int) $teacher->faculty_id;
        $departmentId = (int) $teacher->department_id;
        $groupA = Group::query()->where('code', 'DEMO-A-1')->firstOrFail();
        $groupB = Group::query()->where('code', 'DEMO-B-1')->firstOrFail();

        $inst1 = Institution::query()->firstOrCreate(['bin' => '990000000001']);
        $inst2 = Institution::query()->firstOrCreate(['bin' => '990000000002'], [
            'name' => '№ 5 мектеп-гимназиясы', 'region' => 'Тараз', 'address' => 'Тараз қ., Төле би көш., 5',
            'contract_number' => '17/2026', 'contract_starts_on' => '2026-01-01', 'contract_ends_on' => '2026-12-31', 'quota' => 30,
        ]);
        $inst3 = Institution::query()->firstOrCreate(['bin' => '990000000003'], [
            'name' => '№ 12 орта мектеп', 'region' => 'Алматы', 'address' => 'Алматы қ., Абай даңғ., 12',
        ]);
        $inst4 = Institution::query()->firstOrCreate(['bin' => '990000000004'], [
            'name' => 'М.Х. Дулати атындағы Тараз университеті (зертхана)', 'region' => 'Тараз', 'address' => 'Тараз қ., Сулейменов көш., 7',
            'contract_number' => '3/2026', 'contract_starts_on' => '2026-01-01', 'contract_ends_on' => '2026-12-31', 'quota' => 10,
        ]);

        $students = $this->demoStudents($facultyId, $departmentId, $groupA, $groupB);

        // Spec 124: one order lists a student once, so multi-section demo
        // orders use disjoint halves of the cast (even indices in group A,
        // odd indices in group B).
        $groupAStudents = array_values(array_filter(
            $students,
            static fn (int $index): bool => $index % 2 === 0,
            ARRAY_FILTER_USE_KEY,
        ));
        $groupBStudents = array_values(array_filter(
            $students,
            static fn (int $index): bool => $index % 2 === 1,
            ARRAY_FILTER_USE_KEY,
        ));

        $supervisors = [
            [$teacher, 'Демо Преподаватель, п.ғ.к., доцент'],
            [$teacherB, 'Демо Совмещённый, PhD, ассоциированный профессор'],
        ];
        $places = [
            [$inst2, "«Школа-сад «Болашақ»\nТараз қаласы, № 5 мектеп-гимназиясы"],
            [$inst1, '«Демо организация»'],
            [$inst3, '№ 12 орта мектеп'],
            [$inst4, "М.Х. Дулати атындағы Тараз университеті\nзертхана"],
        ];

        // Drafts are recreated from scratch: drop previous preview drafts by
        // the demo author so re-seeding stays idempotent.
        $draftTitles = [
            "Демо факультеті студенттерін\nоқу практикасына жіберу туралы",
            'Студенттерді өндірістік практикаға жіберу туралы',
        ];
        Order::query()
            ->where('author_id', $author->id)
            ->whereNull('number')
            ->whereIn('title', $draftTitles)
            ->each(function (Order $order): void {
                foreach ([$order->generated_docx_path, $order->generated_pdf_path] as $path) {
                    if ($path !== null) {
                        Storage::disk('local')->delete($path);
                    }
                }
                $order->sections()->delete();
                $order->delete();
            });

        $orders = [
            $this->makeOrder([
                'number' => null, 'type' => 'direction', 'status' => OrderStatus::Draft->value,
                'practice_type_id' => $this->practiceTypeId('study'),
                'author_id' => $author->id, 'faculty_id' => $facultyId, 'department_id' => $departmentId,
                'academic_year' => '2025-2026', 'semester' => 2, 'locale' => 'kk',
                'title' => $draftTitles[0],
                'preamble' => 'БҰЙЫРАМЫН:',
                'basis' => 'Негіздеме: кәсіби тәжірибе бағдарламасы және практика базаларымен жасалған шарттар',
                'signatory_label' => 'Ректор                                      С. Орынбаев',
            ], [[
                'body' => '2025-2026 оқу жылында 2026 жылғы 19 қаңтардан 2026 жылғы 1 мамыр аралығына оқу практикасы ұйымдастырылсын:',
                'starts_on' => '2026-01-19', 'ends_on' => '2026-05-01',
                'groups' => [[
                    'group_id' => $groupA->id,
                    'label' => 'ДЕМО-A-1 мемлекеттік грант негізінде қазақ тобы',
                    'rows' => $this->rows($students, 8, 0, $places, $supervisors),
                ]],
            ]]),
            $this->makeOrder([
                'number' => '582', 'type' => 'direction', 'status' => OrderStatus::Signed->value,
                'practice_type_id' => $this->practiceTypeId('study_psych_ped'),
                'author_id' => $author->id, 'faculty_id' => $facultyId, 'department_id' => $departmentId,
                'academic_year' => '2025-2026', 'semester' => 2, 'locale' => 'kk',
                'registered_at' => '2025-12-19',
                'title' => "Дене шынықтыру және алғашқы\nәскери дайындық факультетінің\n1-2 курс студенттерін оқу\nпрактикасына жіберу туралы",
                'preamble' => 'Қазақстан Республикасы Ғылым және жоғары білім министрінің 2022 жылғы 20 шілдедегі № 2 бұйрығымен бекітілген «Жоғары және жоғары оқу орнынан кейінгі білім берудің мемлекеттік жалпыға міндетті стандарт» талабына, «М.Х. Дулати атындағы Тараз университеті» коммерциялық емес акционерлік қоғамы Жарғысының 94-тармағының 11 тармақшасы және 2024 жылғы 17 желтоқсандағы «Білім алушылардың кәсіби практикасын ұйымдастыру және өткізу туралы» ережесіне сәйкес БҰЙЫРАМЫН:',
                'basis' => 'Негіздеме: факультет отырысының шешімі.',
                'signatory_label' => 'Басқарма Төрағасы-Ректорының у.м.а.          С. Орынбаев',
            ], [[
                'body' => "1. 2025-2026 оқу жылында дене шынықтыру және алғашқы әскери дайындық факультетінің білім беру бағдарламаларында оқитын төмендегі 1 курс студенттерінің оқу практикалары 2026 жылғы 19 қаңтардан 2026 жылғы 1 мамыр аралығына ұйымдастырылсын және көрсетілген мекемелерге жіберіліп, жауапты профессор-оқытушылар құрамы жетекші ретінде тағайындалсын:\n1.1. 6В01405 – «Бастапқы әскери дайындық мұғалімдерін даярлау» білім беру бағдарламасы бойынша оқу (психологиялық-педагогикалық) практикасы:",
                'starts_on' => '2026-01-19', 'ends_on' => '2026-05-01',
                'groups' => [[
                    'group_id' => $groupA->id,
                    'label' => '6В01405-25/1 мемлекеттік грант негізінде қазақ тобы',
                    'rows' => $this->rows($students, 6, 8, $places, $supervisors),
                ]],
            ]]),
            $this->makeOrder([
                'number' => null, 'type' => 'direction', 'status' => OrderStatus::Draft->value,
                'practice_type_id' => $this->practiceTypeId('production'),
                'author_id' => $author->id, 'faculty_id' => $facultyId, 'department_id' => $departmentId,
                'academic_year' => '2025-2026', 'semester' => 2, 'locale' => 'kk',
                'title' => $draftTitles[1],
                'preamble' => 'БҰЙЫРАМЫН:',
                'basis' => 'Негіздеме: өндірістік практика бағдарламасы.',
                'signatory_label' => 'Проректор                                      А. Нұрланов',
            ], [
                [
                    'body' => '1. 2026 жылғы 2 наурыздан 2026 жылғы 24 сәуір аралығына өндірістік практика ұйымдастырылсын:',
                    'starts_on' => '2026-03-02', 'ends_on' => '2026-04-24',
                    'groups' => [[
                        'group_id' => $groupB->id,
                        'label' => 'ДЕМО-B-1 ақылы негізде қазақ тобы',
                        'rows' => $this->rows($groupBStudents, 5, 0, $places, $supervisors),
                    ]],
                ],
                [
                    'body' => '2. 2026 жылғы 27 сәуірден 2026 жылғы 29 мамыр аралығына педагогикалық практиканың мектептегі кезеңі ұйымдастырылсын:',
                    'starts_on' => '2026-04-27', 'ends_on' => '2026-05-29',
                    'groups' => [[
                        'group_id' => $groupA->id,
                        'label' => 'ДЕМО-A-1 мемлекеттік грант негізінде қазақ тобы',
                        // The remaining group-A students; disjoint from
                        // the group-B section above (spec 124).
                        'rows' => $this->rows($groupAStudents, 9, 0, $places, $supervisors),
                    ]],
                ],
            ]),
        ];

        $service = app(OrderDocumentService::class);
        foreach ($orders as $order) {
            try {
                $freshOrder = $order->fresh();
                if ($freshOrder instanceof Order) {
                    $service->generateNow($freshOrder);
                }
                $order->refresh();
                $this->command?->info(
                    "Preview order {$order->id} (".($order->number ?? 'draft').") generated: {$order->generated_pdf_path}",
                );
            } catch (Throwable $e) {
                $this->command?->warn(
                    "Preview order {$order->id} generation failed (is Gotenberg up?): {$e->getMessage()}",
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $attrs
     * @param  list<array{body: string, starts_on: string, ends_on: string, groups: list<array{group_id: int, label: string, rows: list<array<string, mixed>>}>}>  $sections
     */
    private function makeOrder(array $attrs, array $sections): Order
    {
        $order = ($attrs['number'] ?? null) === null
            ? Order::query()->create($attrs)
            : Order::query()->firstOrCreate(['number' => $attrs['number']], $attrs);
        $order->forceFill($attrs)->save();
        $order->sections()->delete();

        foreach ($sections as $sIdx => $section) {
            $sec = OrderSection::create([
                'order_id' => $order->id,
                'sort_order' => $sIdx + 1,
                'number_label' => (string) ($sIdx + 1),
                'body' => $section['body'],
                'starts_on' => $section['starts_on'],
                'ends_on' => $section['ends_on'],
            ]);
            foreach ($section['groups'] as $gIdx => $group) {
                $source = Group::query()->with('program')->find($group['group_id']);
                $program = $source?->program;
                $kkName = $program === null ? null : ($program->name_kk ?: $program->name_ru ?: $program->name_en);
                $ruName = $program === null ? null : ($program->name_ru ?: $program->name_kk ?: $program->name_en);
                $programCode = $program?->code;

                $grp = OrderGroup::create([
                    'order_section_id' => $sec->id,
                    'sort_order' => $gIdx + 1,
                    'group_id' => $group['group_id'],
                    'group_label' => $group['label'],
                    'program_label_kk' => $programCode === null ? null : $programCode.' – '.($kkName ?: $programCode),
                    'program_label_ru' => $programCode === null ? null : $programCode.' – '.($ruName ?: $programCode),
                ]);
                foreach ($group['rows'] as $rIdx => $row) {
                    OrderGroupStudent::create($row + [
                        'order_group_id' => $grp->id,
                        'row_no' => $rIdx + 1,
                    ]);
                }
            }
        }

        return $order->refresh();
    }

    /**
     * @param  list<User>  $pool
     * @param  list<array{0: Institution, 1: string}>  $places
     * @param  list<array{0: User, 1: string}>  $supervisors
     * @return list<array<string, mixed>>
     */
    private function rows(array $pool, int $count, int $offset, array $places, array $supervisors): array
    {
        $rows = [];
        foreach (array_slice($pool, $offset, $count) as $idx => $student) {
            [$inst, $place] = $places[($idx + $offset) % count($places)];
            [$tutor, $label] = $supervisors[($idx + $offset) % count($supervisors)];
            $rows[] = [
                'student_id' => $student->id,
                'institution_id' => $inst->id,
                'tutor_id' => $tutor->id,
                'place_label' => $place,
                'supervisor_label' => $label,
            ];
        }

        return $rows;
    }

    /**
     * @return list<User>
     */
    private function demoStudents(int $facultyId, int $departmentId, Group $groupA, Group $groupB): array
    {
        // Fictional names only: never reuse real student names from samples.
        $names = [
            'Тұрсынов Еркебұлан Маратұлы', 'Қадырова Айжан Болатқызы', 'Нұрғалиев Тимур Серікұлы',
            'Әбдіқалықова Гүлмира Асанқызы', 'Омаров Бекзат Қайратұлы', 'Сәдуақасова Динара Ерланқызы',
            'Ибраев Арман Талғатұлы', 'Жұмаділова Сауле Нұрланқызы', 'Қасымов Олжас Даниярұлы',
            'Мұхаметова Лаура Бақытқызы', 'Байменов Мирас Ерболұлы', 'Шалғымбаева Камила Рүстемқызы',
            'Ермұханов Дәулет Ғаниұлы', 'Төлегенова Ақерке Мұратқызы', 'Уәлиев Бақытжан Сейтұлы',
            'Файзоллаева Гүлназ Ерланқызы', 'Нығметов Мирас Ерболұлы', 'Ілиясова Камила Рүстемқызы',
        ];
        $password = Hash::make((string) config('demo.password'));
        $students = [];

        foreach ($names as $i => $full) {
            $parts = explode(' ', $full);
            $student = User::query()->updateOrCreate(['iin' => sprintf('99000001%04d', $i + 1)], [
                'name' => $full,
                'last_name' => $parts[0], 'first_name' => $parts[1] ?? '', 'middle_name' => $parts[2] ?? '',
                'email' => 'demo-student-'.($i + 1).'@local.test',
                'password' => $password,
                'faculty_id' => $facultyId, 'department_id' => $departmentId,
                'group_id' => $i % 2 === 0 ? $groupA->id : $groupB->id,
                'course' => $i % 2 === 0 ? 2 : 3,
            ]);
            if (! $student->hasRole('student')) {
                $student->assignRole('student');
            }
            $students[] = $student;
        }

        return $students;
    }

    private function practiceTypeId(string $code): ?int
    {
        $id = PracticeType::query()->where('code', $code)->value('id');

        return $id === null ? null : (int) $id;
    }
}
