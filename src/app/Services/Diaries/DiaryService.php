<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DiaryService
{
    /** @var list<string> */
    private const RELATIONS = [
        'assignment.order',
        'assignment.student',
        'assignment.institution',
        'weeks',
        'reviewers.user',
    ];

    public function __construct(
        private readonly WeekGenerator $generator,
        private readonly AuditLogger $audit,
    ) {}

    public function createForAssignment(
        Assignment $assignment,
        string $startsOn,
        string $endsOn,
        User $actor,
    ): Diary {
        if ($assignment->diary()->exists()) {
            throw ValidationException::withMessages([
                'assignment_id' => 'Дневник для этого назначения уже создан.',
            ]);
        }

        /** @var Diary $diary */
        $diary = Diary::query()->create([
            'assignment_id' => $assignment->id,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ]);

        $this->syncWeeks($diary);

        $diary->reviewers()->firstOrCreate([
            'user_id' => $assignment->tutor_id,
        ]);

        $this->audit->log($actor, 'diary.created', $diary, [], [
            'assignment_id' => $assignment->id,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ]);

        return $diary->load(self::RELATIONS);
    }

    public function updateDates(
        Diary $diary,
        string $startsOn,
        string $endsOn,
        User $actor,
    ): Diary {
        if ($diary->final_grade !== null) {
            throw ValidationException::withMessages([
                'diary' => 'Нельзя менять даты после публикации итога.',
            ]);
        }

        $before = [
            'starts_on' => $diary->starts_on->toDateString(),
            'ends_on' => $diary->ends_on->toDateString(),
        ];

        return DB::transaction(function () use ($diary, $startsOn, $endsOn, $actor, $before): Diary {
            $diary->update([
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ]);

            $this->syncWeeks($diary);

            $this->audit->log($actor, 'diary.dates_updated', $diary, $before, [
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ]);

            return $diary->refresh()->load(self::RELATIONS);
        });
    }

    /**
     * Adds weeks up to the new period length and removes trailing draft weeks.
     * Submitted weeks cannot be cut away.
     */
    public function syncWeeks(Diary $diary): void
    {
        $count = $this->generator->count(
            $diary->starts_on->toDateString(),
            $diary->ends_on->toDateString(),
        );

        $existing = $diary->weeks()->pluck('number')->map(static fn ($number): int => (int) $number)->all();

        $blocked = $diary->weeks()
            ->where('number', '>', $count)
            ->where('status', '!=', DiaryWeekStatus::Draft->value)
            ->exists();

        if ($blocked) {
            throw ValidationException::withMessages([
                'ends_on' => 'Нельзя сократить период: за его пределами есть отправленные недели.',
            ]);
        }

        $diary->weeks()
            ->where('number', '>', $count)
            ->get()
            ->each
            ->delete();

        for ($number = 1; $number <= $count; $number++) {
            if (! in_array($number, $existing, true)) {
                $diary->weeks()->create([
                    'number' => $number,
                    'status' => DiaryWeekStatus::Draft->value,
                ]);
            }
        }
    }
}
