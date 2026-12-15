<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\DiaryIndexRequest;
use App\Http\Requests\Orders\PublishDiaryRequest;
use App\Http\Requests\Orders\UpdateDiaryRequest;
use App\Http\Resources\DiaryResource;
use App\Models\Diary;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use App\Services\Grades\FinalGradeService;
use App\Support\DataScope;
use App\Support\DiaryStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DiaryController extends Controller
{
    use ResolvesPerPage;

    /** @var list<string> */
    private const RELATIONS = [
        'assignment.order',
        'assignment.student',
        'assignment.institution',
        'assignment.tutor',
        'weeks.schoolConfirmations.user',
        'reviewers.user',
    ];

    /**
     * The placement chain is only needed when a scope-bound diary flag has to
     * be computed (window extension, 093), so it is not loaded for students,
     * reviewers or `view_all` readers.
     *
     * @var list<string>
     */
    private const PLACEMENT_RELATIONS = [
        'assignment.student.group.program.department.faculty',
        'assignment.student.program.department.faculty',
        'assignment.student.department.faculty',
        'assignment.student.faculty',
    ];

    public function index(DiaryIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Diary::class);

        /** @var User $user */
        $user = $request->user();

        $query = Diary::query()->with($this->relationsFor($user));

        $this->scope($query, $user);

        $assignmentId = $request->integer('filter.assignment_id');
        if ($assignmentId > 0) {
            $query->where('assignment_id', $assignmentId);
        }

        $studentId = $request->integer('filter.student_id');
        if ($studentId > 0) {
            $query->whereHas('assignment', fn (Builder $builder) => $builder->where('student_id', $studentId));
        }

        $orderId = $request->integer('filter.order_id');
        if ($orderId > 0) {
            $query->whereHas('assignment', fn (Builder $builder) => $builder->where('order_id', $orderId));
        }

        $institutionId = $request->integer('filter.institution_id');
        if ($institutionId > 0) {
            $query->whereHas(
                'assignment',
                fn (Builder $builder) => $builder->where('institution_id', $institutionId),
            );
        }

        $tutorId = $request->integer('filter.tutor_id');
        if ($tutorId > 0) {
            $query->whereHas(
                'assignment',
                fn (Builder $builder) => $builder->where('tutor_id', $tutorId),
            );
        }

        $status = $request->string('filter.status')->toString();
        if ($status !== '') {
            DiaryStatus::applyFilter($query, $status);
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');
        $column = in_array($column, ['ends_on', 'starts_on', 'created_at'], true) ? $column : null;

        if ($column !== null) {
            $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');
        }

        $diaries = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return DiaryResource::collection($diaries);
    }

    public function show(Request $request, Diary $diary): DiaryResource
    {
        $this->authorize('view', $diary);

        /** @var User $user */
        $user = $request->user();

        return new DiaryResource($diary->load($this->relationsFor($user)));
    }

    public function update(
        UpdateDiaryRequest $request,
        Diary $diary,
        DiaryService $service,
    ): DiaryResource {
        $this->authorize('update', $diary);

        /** @var User $user */
        $user = $request->user();

        $startsOn = (string) $request->validated('starts_on');
        $endsOn = (string) $request->validated('ends_on');

        return new DiaryResource($service->updateDates($diary, $startsOn, $endsOn, $user));
    }

    public function publish(
        PublishDiaryRequest $request,
        Diary $diary,
        FinalGradeService $grades,
    ): DiaryResource {
        /** @var User $user */
        $user = $request->user();

        return new DiaryResource($grades->publish($diary, $user));
    }

    /**
     * @return list<string>
     */
    private function relationsFor(User $user): array
    {
        // Write scope is placement-only, even when the role also has a read
        // view_all flag, so the placement chain is required for every writer.
        $needsPlacement = $user->can('diaries.manage')
            || $user->can('diaries.manage_past_submission')
            || $user->can('diaries.regrade')
            || $user->can('diaries.extend_submission');

        return $needsPlacement
            ? [...self::RELATIONS, ...self::PLACEMENT_RELATIONS]
            : self::RELATIONS;
    }

    /**
     * @param  Builder<Diary>  $query
     */
    private function scope(Builder $query, User $user): void
    {
        if ($user->can('diaries.view_all')) {
            return;
        }

        $staff = $user->can('orders.view')
            || $user->can('diaries.manage')
            || $user->can('diaries.manage_past_submission')
            || $user->can('diaries.regrade')
            || $user->can('diaries.extend_submission');

        if ($staff) {
            $query->where(function (Builder $inner) use ($user): void {
                $inner->where(
                    fn (Builder $staffQuery) => DataScope::applyToDiaries($staffQuery, $user),
                );

                if ($user->hasRole('student')) {
                    $inner->orWhereHas(
                        'assignment',
                        fn (Builder $assignment) => $assignment->where('student_id', $user->id),
                    );
                }

                $inner->orWhereHas(
                    'reviewers',
                    fn (Builder $reviewer) => $reviewer->where('user_id', $user->id),
                );
            });

            return;
        }

        if ($user->hasRole('student')) {
            $query->whereHas(
                'assignment',
                fn (Builder $builder) => $builder->where('student_id', $user->id),
            );

            return;
        }

        $query->whereHas(
            'reviewers',
            fn (Builder $builder) => $builder->where('user_id', $user->id),
        );
    }
}
