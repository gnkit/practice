<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Institution;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Builds the 15k diaries / 120k weeks fixture for the k6 load script (spec 114
 * Phase 3 P2). Uses batched inserts; intended for a disposable test database.
 */
final class LoadFixtureCommand extends Command
{
    protected $signature = 'practice:load-fixture
        {--diaries=15000 : Number of diaries (one per student)}
        {--weeks=8 : Weeks per diary}
        {--force : Required to write the fixture}';

    protected $description = 'Create a large diary/week fixture for load testing';

    public function handle(): int
    {
        if (! (bool) $this->option('force')) {
            $this->error('Pass --force; this writes a large fixture to the current database.');

            return self::FAILURE;
        }

        $diaries = max(1, (int) $this->option('diaries'));
        $weeksPerDiary = max(1, (int) $this->option('weeks'));
        $now = now();

        /** @var User $tutor */
        $tutor = User::query()->firstOrFail();

        /** @var Institution $institution */
        $institution = Institution::query()->firstOrCreate(['name' => 'LOAD TEST institution']);

        /** @var Order $order */
        $order = Order::query()->firstOrCreate(['number' => 'LOAD-TEST']);

        $startsOn = CarbonImmutable::parse($now->toDateString())->startOfWeek();

        for ($offset = 0; $offset < $diaries; $offset += 500) {
            $size = min(500, $diaries - $offset);
            $iins = [];
            $users = [];

            for ($i = 0; $i < $size; $i++) {
                $iin = (string) (900000000000 + $offset + $i);
                $iins[] = $iin;
                $users[] = [
                    'name' => 'Load Student',
                    'iin' => $iin,
                    'last_name' => 'Load',
                    'first_name' => 'Student',
                    'password' => null,
                    'status' => 'active',
                    'auth_provider' => 'local',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('users')->insert($users);

            /** @var array<int, int> $ids */
            $ids = User::query()
                ->whereIn('iin', $iins)
                ->get(['id', 'iin'])
                ->mapWithKeys(static fn (User $user): array => [(int) $user->iin => (int) $user->id])
                ->all();

            $assignments = [];
            $diaryIds = [];

            foreach ($iins as $iin) {
                $assignments[] = [
                    'order_id' => $order->id,
                    'student_id' => $ids[(int) $iin],
                    'institution_id' => $institution->id,
                    'tutor_id' => $tutor->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $assignmentIds = [];

            foreach (array_chunk($assignments, 500) as $chunk) {
                DB::table('assignments')->insert($chunk);
            }

            // The inserted rows are read back once per chunk to obtain ids.
            $assignmentIds = DB::table('assignments')
                ->where('order_id', $order->id)
                ->whereIn('student_id', array_values($ids))
                ->pluck('id')
                ->all();

            $diaryRows = [];
            $weekRows = [];

            foreach ($assignmentIds as $assignmentId) {
                $diaryRows[] = [
                    'assignment_id' => $assignmentId,
                    'starts_on' => $startsOn->toDateString(),
                    'ends_on' => $startsOn->addDays(7 * $weeksPerDiary - 1)->toDateString(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($diaryRows, 500) as $chunk) {
                DB::table('diaries')->insert($chunk);
            }

            $diaryIds = DB::table('diaries')
                ->whereIn('assignment_id', $assignmentIds)
                ->pluck('id')
                ->all();

            foreach ($diaryIds as $diaryId) {
                for ($week = 1; $week <= $weeksPerDiary; $week++) {
                    $weekStart = $startsOn->addDays(7 * ($week - 1));
                    $weekRows[] = [
                        'diary_id' => $diaryId,
                        'number' => $week,
                        'starts_on' => $weekStart->toDateString(),
                        'ends_on' => $weekStart->addDays(6)->toDateString(),
                        'status' => 'draft',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($weekRows, 1000) as $chunk) {
                DB::table('diary_weeks')->insert($chunk);
            }
        }

        $this->info(sprintf(
            'Fixture: %d diaries, %d weeks per diary (%d total).',
            $diaries,
            $weeksPerDiary,
            $diaries * $weeksPerDiary,
        ));

        return self::SUCCESS;
    }
}
