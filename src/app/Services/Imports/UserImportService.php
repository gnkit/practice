<?php

declare(strict_types=1);

namespace App\Services\Imports;

use App\Enums\ImportBatchStatus;
use App\Enums\UserStatus;
use App\Exceptions\ImportFailureException;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\Program;
use App\Models\ProgramGroup;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\InitialPasswordService;
use App\Support\AcademicCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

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
            'position' => ['должность', 'position'],
            'degree' => ['ученая степень', 'degree'],
            'academic_title' => ['ученое звание', 'academic title'],
        ],
    ];

    /** @var list<string> */
    private const REQUIRED = ['iin', 'last_name', 'first_name'];

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly AuditLogger $audit,
        private readonly InitialPasswordService $initialPassword,
    ) {}

    /**
     * Parses a queued batch and stores the preview rows. The job owns the
     * queue/HTTP boundary; a parse failure marks the batch failed and removes
     * the uploaded file, so no PII is left behind.
     */
    public function previewBatch(ImportBatch $batch, User $actor): ImportBatch
    {
        $this->raiseResourceLimits();

        $path = (string) $batch->file_path;

        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            $this->markFailed($batch, __('messages.imports.read_failed'));

            throw new ImportFailureException(__('messages.imports.read_failed'));
        }

        $batch->forceFill([
            'status' => ImportBatchStatus::Processing,
            'error' => null,
        ])->save();

        try {
            $rows = $this->prepareRows($batch->type, $path);
            $encoded = json_encode($rows, JSON_UNESCAPED_UNICODE);

            if ($encoded === false || strlen($encoded) > (int) config('imports.max_payload_bytes')) {
                throw new ImportFailureException(__('messages.imports.rows_too_large'));
            }
        } catch (\Throwable $exception) {
            $safe = $exception instanceof ImportFailureException;

            if (! $safe) {
                Log::error('Import preview failed', [
                    'batch_id' => $batch->id,
                    'error' => $exception->getMessage(),
                ]);
            }

            $this->markFailed(
                $batch,
                $safe ? $exception->getMessage() : __('messages.imports.failed'),
                true,
            );

            throw $exception;
        }

        $batch->forceFill([
            'status' => ImportBatchStatus::Previewed,
            'preview_hash' => $this->hashRows($rows),
            'rows' => $rows,
            'counts' => $this->counts($rows),
            'error' => null,
        ])->save();

        $this->audit->log($actor, 'import.previewed', $batch, [], [
            'type' => $batch->type,
            'rows' => count($rows),
        ]);

        return $batch->refresh();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function prepareRows(string $type, string $path): array
    {
        $sheet = $this->reader->read(Storage::disk('local')->path($path));

        $headerToField = $this->mapHeaders($type, $sheet['headers']);
        $missing = array_diff(self::REQUIRED, array_values($headerToField));

        if ($missing !== []) {
            throw new ImportFailureException(
                __('messages.imports.missing_columns', [
                    'columns' => implode(', ', $this->humanHeaders($missing)),
                ]),
            );
        }

        $lookups = $this->lookups();

        $prepared = [];

        foreach ($sheet['rows'] as $row) {
            $prepared[] = [
                'line' => $row['line'],
                'values' => $this->rowValues($row['values'], $headerToField),
            ];
        }

        // Release the full 50-column row set before the per-row analysis.
        unset($sheet);

        $iins = [];
        $emails = [];

        foreach ($prepared as $row) {
            $iin = preg_replace('/\D+/', '', $row['values']['iin'] ?? '') ?? '';

            if (preg_match('/^\d{12}$/', $iin) === 1) {
                $iins[] = $iin;
            }

            $email = mb_strtolower(trim((string) ($row['values']['email'] ?? '')));

            if ($email !== '') {
                $emails[] = $email;
            }
        }

        /** @var Collection<string, User> $existingUsers */
        $existingUsers = User::query()
            ->whereIn('iin', array_values(array_unique($iins)))
            ->with('roles')
            ->get()
            ->keyBy('iin');

        /** @var array<string, true> $existingEmails */
        $existingEmails = User::query()
            ->whereIn('email', array_values(array_unique($emails)))
            ->pluck('email')
            ->mapWithKeys(static fn (mixed $email): array => [mb_strtolower((string) $email) => true])
            ->all();

        $seen = [];
        $seenEmails = [];
        $rows = [];

        foreach ($prepared as $row) {
            $values = $row['values'];
            $iin = preg_replace('/\D+/', '', $values['iin'] ?? '') ?? '';
            $email = mb_strtolower(trim((string) ($values['email'] ?? '')));
            $existingUser = $existingUsers->get($iin);
            $emailTaken = $email !== ''
                && (isset($seenEmails[$email]) || isset($existingEmails[$email]))
                && ($existingUser === null || mb_strtolower((string) $existingUser->email) !== $email);

            if ($email !== '') {
                $seenEmails[$email] = true;
            }

            $rows[] = $this->analyseRow(
                $type,
                $row['line'],
                $values,
                $seen,
                $lookups,
                $existingUser,
                $emailTaken,
            );
        }

        return $rows;
    }

    private function markFailed(ImportBatch $batch, string $message, bool $deleteFile = false): void
    {
        $payload = [
            'status' => ImportBatchStatus::Failed,
            'error' => mb_substr($message, 0, 500),
            'rows' => null,
        ];

        if ($deleteFile && $batch->file_path !== null) {
            Storage::disk('local')->delete($batch->file_path);
            $payload['file_path'] = null;
        }

        $batch->forceFill($payload)->save();
    }

    public function commit(ImportBatch $batch, User $actor): ImportBatch
    {
        $this->raiseResourceLimits();

        if ($batch->status === ImportBatchStatus::Committed) {
            return $batch;
        }

        $role = $batch->type === 'students' ? 'student' : 'teacher';
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];

        /** @var ImportBatch $batch */
        $batch = DB::transaction(function () use ($batch, $actor): ImportBatch {
            /** @var ImportBatch $locked */
            $locked = ImportBatch::query()
                ->whereKey($batch->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === ImportBatchStatus::Committed) {
                return $locked;
            }

            if ($locked->status === ImportBatchStatus::Processing) {
                $staleBefore = now()->subMinutes((int) config('imports.processing_timeout_minutes'));

                if ($locked->updated_at === null || $locked->updated_at->gt($staleBefore)) {
                    throw new ImportFailureException(__('messages.imports.commit_in_progress'));
                }

                // The previous worker died mid-commit; the already committed
                // chunks are idempotent by IIN, so the retry can continue.
                $this->audit->log($actor, 'import.commit_recovered', $locked);
            } elseif ($locked->status === ImportBatchStatus::Failed) {
                if ($locked->rows === null || $locked->preview_hash === null) {
                    throw new ImportFailureException(__('messages.imports.commit_not_ready'));
                }
            } elseif ($locked->status !== ImportBatchStatus::Previewed) {
                throw new ImportFailureException(__('messages.imports.commit_not_ready'));
            }

            if ($locked->rows === null) {
                throw new ImportFailureException(__('messages.imports.commit_not_ready'));
            }

            $rows = $locked->rows ?? [];

            if ($locked->preview_hash !== null
                && ! hash_equals($locked->preview_hash, $this->hashRows($rows))) {
                throw new ImportFailureException(__('messages.imports.stale_preview'));
            }

            $locked->forceFill([
                'status' => ImportBatchStatus::Processing,
                'error' => null,
            ])->save();

            return $locked;
        });

        if ($batch->status === ImportBatchStatus::Committed) {
            return $batch;
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $batch->rows ?? [];

        try {
            foreach (array_chunk($rows, 500) as $chunk) {
                $this->commitChunk($chunk, $role, $counts);
            }

            $batch = DB::transaction(function () use ($batch, $counts, $actor): ImportBatch {
                /** @var ImportBatch $locked */
                $locked = ImportBatch::query()
                    ->whereKey($batch->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $locked->forceFill([
                    'status' => ImportBatchStatus::Committed,
                    'rows' => null,
                    'counts' => $counts,
                ])->save();

                $this->audit->log($actor, 'import.committed', $locked, [], $counts);

                return $locked;
            });
        } catch (\Throwable $exception) {
            // Chunks already committed stay committed, so the batch is marked
            // failed with the counts reached so far. A retry re-applies by IIN
            // and does not duplicate the users created before the failure.
            ImportBatch::query()->whereKey($batch->getKey())->update([
                'status' => ImportBatchStatus::Failed,
                'counts' => $counts,
                'error' => __('messages.imports.commit_failed'),
            ]);

            Log::error('Import commit failed', [
                'batch_id' => $batch->id,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        $filePath = $batch->file_path;
        $fileRemoved = false;

        if ($filePath !== null) {
            $fileRemoved = Storage::disk('local')->delete($filePath);

            if ($fileRemoved) {
                $batch->forceFill(['file_path' => null])->save();
            }
        }

        return $batch->refresh();
    }

    /**
     * @param  list<array<string, mixed>>  $chunk
     * @param  array{created: int, updated: int, skipped: int, errors: int}  $counts
     */
    private function commitChunk(array $chunk, string $role, array &$counts): void
    {
        DB::transaction(function () use ($chunk, $role, &$counts): void {
            /** @var list<string> $iins */
            $iins = [];

            foreach ($chunk as $row) {
                if (($row['action'] ?? 'error') !== 'error' && isset($row['data']['iin'])) {
                    $iins[] = (string) $row['data']['iin'];
                }
            }

            /** @var Collection<string, User> $users */
            $users = User::query()
                ->whereIn('iin', array_values(array_unique($iins)))
                ->with('roles')
                ->get()
                ->keyBy('iin');

            foreach ($chunk as $row) {
                if (($row['action'] ?? 'error') === 'error') {
                    $counts['errors']++;

                    continue;
                }

                /** @var array<string, mixed> $data */
                $data = $row['data'];
                /** @var User|null $user */
                $user = $users->get((string) $data['iin']);

                try {
                    if ($user === null) {
                        $created = $this->createUser($data, $role);
                        $users->put((string) $data['iin'], $created);
                        $counts['created']++;

                        continue;
                    }

                    if (! $user->hasRole($role)) {
                        $counts['errors']++;

                        continue;
                    }

                    $this->updateUser($user, $data);
                    $counts['updated']++;
                } catch (QueryException) {
                    $counts['errors']++;
                }
            }
        });
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function hashRows(array $rows): string
    {
        return hash('sha256', (string) json_encode(
            $this->canonicalize($rows),
            JSON_UNESCAPED_UNICODE,
        ));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value);

        return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
    }

    /**
     * Import is the only request that needs more than the default 512M/60s.
     * The limits are raised per request, not for every PHP worker.
     */
    private function raiseResourceLimits(): void
    {
        ini_set('memory_limit', (string) config('imports.memory_limit'));
        set_time_limit(max(1, (int) config('imports.time_limit')));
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
            'position' => $data['position'] ?? null,
            'degree' => $data['degree'] ?? null,
            'academic_title' => $data['academic_title'] ?? null,
        ]);
        $user->forceFill([
            'status' => UserStatus::Active,
            'auth_provider' => 'local',
        ])->save();
        $this->initialPassword->apply($user);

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

        // Supervisor attributes (116): a present column is authoritative, so a
        // blank cell clears the value on re-import.
        foreach (['position', 'degree', 'academic_title'] as $field) {
            if (in_array($field, $present, true)) {
                $payload[$field] = $data[$field] ?? null;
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
    private function analyseRow(
        string $type,
        int $line,
        array $values,
        array &$seen,
        array $lookups,
        ?User $existingUser,
        bool $emailTaken,
    ): array {
        $errors = [];
        $reason = null;
        $iin = preg_replace('/\D+/', '', $values['iin'] ?? '') ?? '';

        if (preg_match('/^\d{12}$/', $iin) !== 1) {
            $errors[] = __('messages.common.invalid_iin');
        } elseif (isset($seen[$iin])) {
            $errors[] = __('messages.imports.iin_duplicate', ['line' => $seen[$iin]]);
        } else {
            $seen[$iin] = $line;
        }

        if ($emailTaken) {
            $errors[] = __('messages.imports.email_taken');
        }

        if ($existingUser !== null) {
            $expectedRole = $type === 'students' ? 'student' : 'teacher';

            // Re-import must never turn a teacher into a student (or the other
            // way around) by silently updating the profile behind that IIN.
            if (! $existingUser->hasRole($expectedRole)) {
                $reason = 'role_conflict';
                $errors[] = __('messages.imports.role_conflict', [
                    'role' => __('roles.'.$expectedRole),
                ]);
            }
        }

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
            'position' => $type === 'teachers' ? $this->optionalText($values['position'] ?? '') : null,
            'degree' => $type === 'teachers' ? $this->optionalText($values['degree'] ?? '') : null,
            'academic_title' => $type === 'teachers' ? $this->optionalText($values['academic_title'] ?? '') : null,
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
            'reason' => $reason,
            'errors' => $errors,
            'data' => $data,
        ];
    }

    /**
     * Trimmed nullable string for optional imported columns.
     */
    private function optionalText(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, list<int>>  $map
     * @param  list<string>  $errors
     */
    private function matchLookup(string $value, array $map, string $label, array &$errors): ?int
    {
        $normalized = SpreadsheetReader::normalizeHeader($value);

        if ($normalized === '') {
            return null;
        }

        if (isset($map[$normalized])) {
            return $this->resolveLookup($map[$normalized], $label, $value, $errors);
        }

        $errors[] = (string) __('messages.imports.lookup_not_found', [
            'field' => $label,
            'value' => $value,
        ]);

        return null;
    }

    /**
     * Match an academic programme/programme-group by its normalized code or
     * by a localized name. Platonus cells look like
     * "(6B02113) Дизайн интерьера" or "B031".
     *
     * @param  array<string, list<int>>  $map
     * @param  list<string>  $errors
     */
    private function matchCodeLookup(string $value, array $map, string $label, array &$errors): ?int
    {
        if (trim($value) === '') {
            return null;
        }

        $code = AcademicCode::parse($value)['code'];

        if ($code !== '' && isset($map[$code])) {
            return $this->resolveLookup($map[$code], $label, $value, $errors);
        }

        $normalized = SpreadsheetReader::normalizeHeader($value);

        if ($normalized !== '' && isset($map[$normalized])) {
            return $this->resolveLookup($map[$normalized], $label, $value, $errors);
        }

        $errors[] = (string) __('messages.imports.lookup_not_found', [
            'field' => $label,
            'value' => $value,
        ]);

        return null;
    }

    /**
     * @param  list<int>  $ids
     * @param  list<string>  $errors
     */
    private function resolveLookup(array $ids, string $label, string $value, array &$errors): ?int
    {
        $ids = array_values(array_unique($ids));

        if (count($ids) === 1) {
            return $ids[0];
        }

        $errors[] = (string) __('messages.imports.lookup_ambiguous', [
            'field' => $label,
            'value' => $value,
        ]);

        return null;
    }

    /**
     * @return array{
     *     faculties: array<string, list<int>>,
     *     departments: array<string, list<int>>,
     *     groups: array<string, list<int>>,
     *     programs: array<string, list<int>>,
     *     program_groups: array<string, list<int>>,
     *     program_groups_by_program: array<int, int>
     * }
     */
    private function lookups(): array
    {
        return [
            'faculties' => $this->lookupMap(Faculty::query()->get()),
            'departments' => $this->lookupMap(Department::query()->get()),
            'groups' => $this->lookupMap(
                Group::query()->get(),
                static fn (Model $group): array => [
                    SpreadsheetReader::normalizeHeader((string) $group->getAttribute('code')),
                ],
            ),
            'programs' => $this->lookupMap(
                Program::query()->get(),
                static fn (Model $program): array => [
                    AcademicCode::normalize((string) $program->getAttribute('code')),
                ],
            ),
            'program_groups' => $this->lookupMap(
                ProgramGroup::query()->get(),
                static fn (Model $group): array => [
                    AcademicCode::normalize((string) $group->getAttribute('code')),
                ],
            ),
            'program_groups_by_program' => Program::query()
                ->whereNotNull('program_group_id')
                ->pluck('program_group_id', 'id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all(),
        ];
    }

    /**
     * Map every localized name (and optional code) to the entity ids that
     * carry it. A key with more than one id is ambiguous, never "first wins".
     *
     * @param  iterable<Model>  $entities
     * @param  (callable(Model): list<string>)|null  $extraKeys
     * @return array<string, list<int>>
     */
    private function lookupMap(iterable $entities, ?callable $extraKeys = null): array
    {
        $map = [];

        foreach ($entities as $entity) {
            $id = (int) $entity->getKey();

            foreach (['name_ru', 'name_kk', 'name_en'] as $column) {
                $this->addLookupKey(
                    $map,
                    SpreadsheetReader::normalizeHeader((string) $entity->getAttribute($column)),
                    $id,
                );
            }

            if ($extraKeys !== null) {
                foreach ($extraKeys($entity) as $key) {
                    $this->addLookupKey($map, $key, $id);
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<string, list<int>>  $map
     */
    private function addLookupKey(array &$map, string $key, int $id): void
    {
        if ($key === '') {
            return;
        }

        $ids = $map[$key] ?? [];

        if (! in_array($id, $ids, true)) {
            $ids[] = $id;
        }

        $map[$key] = $ids;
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
