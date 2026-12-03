<?php

declare(strict_types=1);

namespace App\Services\Imports;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\Program;
use App\Models\ProgramGroup;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\AcademicCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Two-step spreadsheet import: preview first, then commit.
 *
 * Rows are matched by IIN. Existing users keep their role and password;
 * only profile fields listed in the tech doc are updated.
 */
final class UserImportService
{
    /** @var list<string> */
    public const TYPES = ['students', 'teachers'];

    /**
     * Canonical field => accepted header aliases (normalised).
     *
     * @var array<string, array<string, list<string>>>
     */
    private const ALIASES = [
        'students' => [
            'iin' => ['иин', 'iin', 'жсн'],
            'last_name' => ['фамилия', 'тегі', 'last name', 'lastname'],
            'first_name' => ['имя', 'аты', 'first name', 'firstname'],
            'middle_name' => ['отчество', 'әкесінің аты', 'middle name'],
            'email' => ['email', 'e mail', 'почта'],
            'group' => ['группа', 'топ', 'group'],
            'faculty' => ['факультет', 'faculty'],
            'department' => ['кафедра', 'department'],
            'course' => ['курс', 'курсы', 'course'],
            'program' => ['специализация образовательная программа', 'образовательная программа', 'program'],
            'program_group' => [
                'специальность группа образовательных программ',
                'группа образовательных программ',
                'гоп',
                'gop',
                'program group',
            ],
        ],
        'teachers' => [
            'iin' => ['иин', 'iin', 'жсн'],
            'last_name' => ['фамилия', 'тегі', 'last name', 'lastname'],
            'first_name' => ['имя', 'аты', 'first name', 'firstname'],
            'middle_name' => ['отчество', 'әкесінің аты', 'middle name'],
            'email' => ['email', 'e mail', 'почта'],
            'faculty' => ['факультет', 'faculty'],
            'department' => ['кафедра', 'department'],
        ],
    ];

    /** @var list<string> */
    private const REQUIRED = ['iin', 'last_name', 'first_name'];

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly AuditLogger $audit,
    ) {}

    public function preview(string $type, UploadedFile $file, User $actor): ImportBatch
    {
        $path = $file->store('imports', 'local');

        if ($path === false) {
            throw new RuntimeException(__('messages.common.file_save_failed'));
        }

        $absolute = Storage::disk('local')->path($path);
        $sheet = $this->reader->read($absolute);

        $headerToField = $this->mapHeaders($type, $sheet['headers']);
        $missing = array_diff(self::REQUIRED, array_values($headerToField));

        if ($missing !== []) {
            Storage::disk('local')->delete($path);

            throw new RuntimeException(
                __('messages.imports.missing_columns', [
                    'columns' => implode(', ', $this->humanHeaders($missing)),
                ]),
            );
        }

        $lookups = $this->lookups();
        $seen = [];
        $rows = [];

        foreach ($sheet['rows'] as $row) {
            $values = $this->rowValues($row['values'], $headerToField);
            $rows[] = $this->analyseRow($type, $row['line'], $values, $seen, $lookups);
        }

        $batch = ImportBatch::query()->create([
            'type' => $type,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'status' => 'previewed',
            'rows' => $rows,
            'counts' => $this->counts($rows),
            'created_by' => $actor->id,
        ]);

        $this->audit->log($actor, 'import.previewed', $batch, [], [
            'type' => $type,
            'rows' => count($rows),
        ]);

        return $batch;
    }

    public function commit(ImportBatch $batch, User $actor): ImportBatch
    {
        if ($batch->status === 'committed') {
            throw new RuntimeException(__('messages.imports.already_committed'));
        }

        $role = $batch->type === 'students' ? 'student' : 'teacher';
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];

        DB::transaction(function () use ($batch, $role, &$counts): void {
            foreach ($batch->rows ?? [] as $row) {
                if ($row['action'] === 'error') {
                    $counts['errors']++;

                    continue;
                }

                /** @var array<string, mixed> $data */
                $data = $row['data'];
                /** @var User|null $user */
                $user = User::query()->where('iin', $data['iin'])->first();

                if ($user === null) {
                    $user = $this->createUser($data, $role);
                    $counts['created']++;

                    continue;
                }

                $this->updateUser($user, $data);
                $counts['updated']++;
            }
        });

        $batch->forceFill([
            'status' => 'committed',
            'counts' => $counts,
        ])->save();

        $filePath = $batch->file_path;
        $fileRemoved = false;

        if ($filePath !== null) {
            $fileRemoved = Storage::disk('local')->delete($filePath);

            if ($fileRemoved) {
                $batch->forceFill(['file_path' => null])->save();
            }
        }

        $this->audit->log($actor, 'import.committed', $batch, [], [
            ...$counts,
            'file_removed' => $fileRemoved,
        ]);

        return $batch->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createUser(array $data, string $role): User
    {
        /** @var User $user */
        $user = User::query()->create([
            'iin' => $data['iin'],
            'name' => trim(implode(' ', array_filter([
                $data['last_name'] ?? null,
                $data['first_name'] ?? null,
                $data['middle_name'] ?? null,
            ]))),
            'last_name' => $data['last_name'] ?? null,
            'first_name' => $data['first_name'] ?? null,
            'middle_name' => $data['middle_name'] ?? null,
            'email' => $data['email'] ?? null,
            'faculty_id' => $data['faculty_id'] ?? null,
            'department_id' => $data['department_id'] ?? null,
            'program_id' => $data['program_id'] ?? null,
            'program_group_id' => $data['program_group_id'] ?? null,
            'group_id' => $data['group_id'] ?? null,
            'course' => $data['course'] ?? null,
            'status' => 'pending',
            'auth_provider' => 'local',
            'must_change_password' => false,
        ]);

        $user->syncRoles([$role]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateUser(User $user, array $data): void
    {
        $payload = [
            'last_name' => $data['last_name'],
            'first_name' => $data['first_name'],
            'middle_name' => $data['middle_name'] ?? null,
        ];

        foreach (['email', 'faculty_id', 'department_id', 'group_id'] as $field) {
            if (($data[$field] ?? null) !== null) {
                $payload[$field] = $data[$field];
            }
        }

        // A present column is authoritative, even when its cell is blank.
        // This keeps programme/programme-group/course consistent on re-import
        // while a file without these columns leaves existing values intact.
        /** @var list<string> $present */
        $present = $data['present_fields'] ?? [];

        if (in_array('program', $present, true)) {
            $payload['program_id'] = $data['program_id'] ?? null;
            $payload['program_group_id'] = $data['program_group_id'] ?? null;
        } elseif (in_array('program_group', $present, true)) {
            $payload['program_group_id'] = $data['program_group_id'] ?? null;
        }

        if (in_array('course', $present, true)) {
            $payload['course'] = $data['course'] ?? null;
        }

        $payload['name'] = trim(implode(' ', array_filter([
            $payload['last_name'],
            $payload['first_name'],
            $payload['middle_name'],
        ])));

        $user->forceFill($payload)->save();
    }

    /**
     * @param  array<string, string>  $values
     * @param  array<string, int>  $seen
     * @param  array<string, mixed>  $lookups
     * @return array<string, mixed>
     */
    private function analyseRow(string $type, int $line, array $values, array &$seen, array $lookups): array
    {
        $errors = [];
        $iin = preg_replace('/\D+/', '', $values['iin'] ?? '') ?? '';

        if (preg_match('/^\d{12}$/', $iin) !== 1) {
            $errors[] = __('messages.common.invalid_iin');
        } elseif (isset($seen[$iin])) {
            $errors[] = __('messages.imports.iin_duplicate', ['line' => $seen[$iin]]);
        } else {
            $seen[$iin] = $line;
        }

        $existingUser = preg_match('/^\d{12}$/', $iin) === 1
            ? User::query()->select(['id', 'program_id'])->where('iin', $iin)->first()
            : null;

        foreach (['last_name', 'first_name'] as $field) {
            if (($values[$field] ?? '') === '') {
                $errors[] = __('messages.imports.field_required', [
                    'field' => $this->fieldLabel($field),
                ]);
            }
        }

        $email = $values['email'] ?? '';
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = __('messages.imports.email_invalid');
        }

        $facultyId = $this->matchLookup(
            $values['faculty'] ?? '',
            $lookups['faculties'],
            __('messages.imports.lookup.faculty'),
            $errors,
        );
        $departmentId = $this->matchLookup(
            $values['department'] ?? '',
            $lookups['departments'],
            __('messages.imports.lookup.department'),
            $errors,
        );
        $groupId = $type === 'students'
            ? $this->matchLookup(
                $values['group'] ?? '',
                $lookups['groups'],
                __('messages.imports.lookup.group'),
                $errors,
            )
            : null;
        $programId = $type === 'students'
            ? $this->matchCodeLookup(
                $values['program'] ?? '',
                $lookups['programs'],
                __('messages.imports.lookup.program'),
                $errors,
            )
            : null;
        $programGroupId = $type === 'students'
            ? $this->matchCodeLookup(
                $values['program_group'] ?? '',
                $lookups['program_groups'],
                __('messages.imports.lookup.program_group'),
                $errors,
            )
            : null;

        $hasProgramColumn = array_key_exists('program', $values);
        $hasProgramGroupColumn = array_key_exists('program_group', $values);

        if ($type === 'students') {
            // When the file has no programme column, an existing user's
            // programme still has to agree with an explicitly imported group.
            $existingProgramId = ! $hasProgramColumn ? $existingUser?->program_id : null;
            $effectiveProgramId = $programId ?? $existingProgramId;
            $programGroupOfProgram = $effectiveProgramId !== null
                ? ($lookups['program_groups_by_program'][$effectiveProgramId] ?? null)
                : null;

            if ($programGroupId === null && $hasProgramColumn) {
                $programGroupId = $programGroupOfProgram;
            } elseif (
                $programGroupId !== null
                && $programGroupOfProgram !== null
                && $programGroupOfProgram !== $programGroupId
            ) {
                $errors[] = __('messages.imports.program_group_mismatch');
            }
        }

        $course = null;
        $courseRaw = trim($values['course'] ?? '');

        if ($type === 'students' && $courseRaw !== '') {
            if (preg_match('/^\d+$/', $courseRaw) === 1) {
                $course = (int) $courseRaw;
            }

            if ($course === null || $course < 1 || $course > 6) {
                $course = null;
                $errors[] = __('messages.imports.course_invalid', ['value' => $courseRaw]);
            }
        }

        $data = [
            'iin' => $iin,
            'last_name' => $values['last_name'] ?? '',
            'first_name' => $values['first_name'] ?? '',
            'middle_name' => ($values['middle_name'] ?? '') !== '' ? $values['middle_name'] : null,
            'email' => $email !== '' ? $email : null,
            'faculty_id' => $facultyId,
            'department_id' => $departmentId,
            'program_id' => $programId,
            'program_group_id' => $programGroupId,
            'group_id' => $groupId,
            'course' => $course,
            'present_fields' => array_keys($values),
        ];

        $exists = $existingUser !== null;

        return [
            'line' => $line,
            'iin' => $iin,
            'full_name' => trim(implode(' ', array_filter([
                $data['last_name'],
                $data['first_name'],
                $data['middle_name'],
            ]))),
            'action' => $errors !== [] ? 'error' : ($exists ? 'update' : 'create'),
            'errors' => $errors,
            'data' => $data,
        ];
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $errors
     */
    private function matchLookup(string $value, array $map, string $label, array &$errors): ?int
    {
        $normalized = SpreadsheetReader::normalizeHeader($value);

        if ($normalized === '') {
            return null;
        }

        if (isset($map[$normalized])) {
            return $map[$normalized];
        }

        $errors[] = (string) __('messages.imports.lookup_not_found', [
            'field' => $label,
            'value' => $value,
        ]);

        return null;
    }

    /**
     * Match an academic programme/programme-group by its normalized code.
     * Platonus cells look like "(6B02113) Дизайн интерьера" or "B031".
     *
     * @param  array<string, int>  $map
     * @param  list<string>  $errors
     */
    private function matchCodeLookup(string $value, array $map, string $label, array &$errors): ?int
    {
        if (trim($value) === '') {
            return null;
        }

        $code = AcademicCode::parse($value)['code'];

        if ($code !== '' && isset($map[$code])) {
            return $map[$code];
        }

        $errors[] = (string) __('messages.imports.lookup_not_found', [
            'field' => $label,
            'value' => $value,
        ]);

        return null;
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function lookups(): array
    {
        return [
            'faculties' => $this->lookupMap(Faculty::query()->pluck('name_ru', 'id')),
            'departments' => $this->lookupMap(Department::query()->pluck('name_ru', 'id')),
            'groups' => $this->lookupMap(Group::query()->pluck('code', 'id')),
            'programs' => $this->codeLookupMap(Program::query()->pluck('code', 'id')),
            'program_groups' => $this->codeLookupMap(ProgramGroup::query()->pluck('code', 'id')),
            'program_groups_by_program' => Program::query()
                ->whereNotNull('program_group_id')
                ->pluck('program_group_id', 'id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all(),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $items
     * @return array<string, int>
     */
    private function lookupMap(Collection $items): array
    {
        $map = [];

        foreach ($items as $id => $name) {
            $map[SpreadsheetReader::normalizeHeader((string) $name)] = (int) $id;
        }

        return $map;
    }

    /**
     * @param  Collection<int, mixed>  $items
     * @return array<string, int>
     */
    private function codeLookupMap(Collection $items): array
    {
        $map = [];

        foreach ($items as $id => $code) {
            $normalized = AcademicCode::normalize((string) $code);

            if ($normalized !== '') {
                $map[$normalized] = (int) $id;
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, string>
     */
    private function mapHeaders(string $type, array $headers): array
    {
        $aliases = self::ALIASES[$type] ?? [];
        $map = [];

        foreach ($headers as $header) {
            foreach ($aliases as $field => $names) {
                if (in_array($header, $names, true)) {
                    $map[$header] = $field;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $values
     * @param  array<string, string>  $headerToField
     * @return array<string, string>
     */
    private function rowValues(array $values, array $headerToField): array
    {
        $mapped = [];

        foreach ($headerToField as $header => $field) {
            $mapped[$field] = trim($values[$header] ?? '');
        }

        return $mapped;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function counts(array $rows): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];

        foreach ($rows as $row) {
            $action = $row['action'] ?? 'error';
            $key = $action === 'create' ? 'created' : ($action === 'update' ? 'updated' : 'errors');
            $counts[$key]++;
        }

        return $counts;
    }

    /**
     * @param  array<int, string>  $fields
     * @return list<string>
     */
    private function humanHeaders(array $fields): array
    {
        return array_values(array_map(
            fn (string $field): string => $this->fieldLabel($field),
            $fields,
        ));
    }

    private function fieldLabel(string $field): string
    {
        return match ($field) {
            'iin' => __('messages.imports.field.iin'),
            'last_name' => __('messages.imports.field.last_name'),
            'first_name' => __('messages.imports.field.first_name'),
            default => $field,
        };
    }
}
