<?php

declare(strict_types=1);

namespace App\Services\Imports;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\AuditLogger;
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
            'iin' => ['иин', 'iin'],
            'last_name' => ['фамилия', 'тегі', 'last name', 'lastname'],
            'first_name' => ['имя', 'аты', 'first name', 'firstname'],
            'middle_name' => ['отчество', 'әкесінің аты', 'middle name'],
            'phone' => ['телефон', 'phone', 'телефон номері', 'номер телефона'],
            'email' => ['email', 'e mail', 'почта'],
            'group' => ['группа', 'топ', 'group'],
            'faculty' => ['факультет', 'faculty'],
            'department' => ['кафедра', 'department'],
        ],
        'teachers' => [
            'iin' => ['иин', 'iin'],
            'last_name' => ['фамилия', 'тегі', 'last name', 'lastname'],
            'first_name' => ['имя', 'аты', 'first name', 'firstname'],
            'middle_name' => ['отчество', 'әкесінің аты', 'middle name'],
            'phone' => ['телефон', 'phone', 'телефон номері', 'номер телефона'],
            'email' => ['email', 'e mail', 'почта'],
            'faculty' => ['факультет', 'faculty'],
            'department' => ['кафедра', 'department'],
            'position' => ['должность', 'лауазымы', 'position'],
            'academic_degree' => ['ученая степень', 'учёная степень', 'degree'],
            'academic_title' => ['ученое звание', 'учёное звание', 'title'],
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
            throw new RuntimeException('Не удалось сохранить файл.');
        }

        $absolute = Storage::disk('local')->path($path);
        $sheet = $this->reader->read($absolute);

        $headerToField = $this->mapHeaders($type, $sheet['headers']);
        $missing = array_diff(self::REQUIRED, array_values($headerToField));

        if ($missing !== []) {
            Storage::disk('local')->delete($path);

            throw new RuntimeException(
                'В файле нет обязательных колонок: '.implode(', ', $this->humanHeaders($missing)).'.',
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
            throw new RuntimeException('Этот импорт уже применён.');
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

        $this->audit->log($actor, 'import.committed', $batch, [], $counts);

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
            'phone' => $data['phone'] ?? null,
            'faculty_id' => $data['faculty_id'] ?? null,
            'department_id' => $data['department_id'] ?? null,
            'group_id' => $data['group_id'] ?? null,
            'position' => $data['position'] ?? null,
            'academic_degree' => $data['academic_degree'] ?? null,
            'academic_title' => $data['academic_title'] ?? null,
            'status' => 'pending',
            'auth_provider' => 'local',
            'must_change_password' => false,
        ]);

        $user->assignRole($role);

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

        foreach (['phone', 'email', 'faculty_id', 'department_id', 'group_id', 'position', 'academic_degree', 'academic_title'] as $field) {
            if (($data[$field] ?? null) !== null) {
                $payload[$field] = $data[$field];
            }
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
            $errors[] = 'ИИН должен содержать 12 цифр.';
        } elseif (isset($seen[$iin])) {
            $errors[] = 'ИИН повторяется в файле (строка '.$seen[$iin].').';
        } else {
            $seen[$iin] = $line;
        }

        foreach (['last_name' => 'Фамилия', 'first_name' => 'Имя'] as $field => $label) {
            if (($values[$field] ?? '') === '') {
                $errors[] = $label.' не заполнено.';
            }
        }

        $email = $values['email'] ?? '';
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Некорректный email.';
        }

        $facultyId = $this->matchLookup($values['faculty'] ?? '', $lookups['faculties'], 'Факультет', $errors);
        $departmentId = $this->matchLookup($values['department'] ?? '', $lookups['departments'], 'Кафедра', $errors);
        $groupId = $type === 'students'
            ? $this->matchLookup($values['group'] ?? '', $lookups['groups'], 'Группа', $errors)
            : null;

        $data = [
            'iin' => $iin,
            'last_name' => $values['last_name'] ?? '',
            'first_name' => $values['first_name'] ?? '',
            'middle_name' => ($values['middle_name'] ?? '') !== '' ? $values['middle_name'] : null,
            'phone' => ($values['phone'] ?? '') !== '' ? $values['phone'] : null,
            'email' => $email !== '' ? $email : null,
            'faculty_id' => $facultyId,
            'department_id' => $departmentId,
            'group_id' => $groupId,
            'position' => ($values['position'] ?? '') !== '' ? $values['position'] : null,
            'academic_degree' => ($values['academic_degree'] ?? '') !== '' ? $values['academic_degree'] : null,
            'academic_title' => ($values['academic_title'] ?? '') !== '' ? $values['academic_title'] : null,
        ];

        $exists = preg_match('/^\d{12}$/', $iin) === 1
            && User::query()->where('iin', $iin)->exists();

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

        $errors[] = $label.' «'.$value.'» не найдена в справочнике.';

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
        $labels = [
            'iin' => 'ИИН',
            'last_name' => 'Фамилия',
            'first_name' => 'Имя',
        ];

        return array_values(array_map(
            static fn (string $field): string => $labels[$field] ?? $field,
            $fields,
        ));
    }
}
