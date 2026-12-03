<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Enums\DiaryWeekStatus;
use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\PublishDiaryRequest;
use App\Http\Requests\Orders\UpdateDiaryRequest;
use App\Http\Resources\DiaryResource;
use App\Models\Diary;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use App\Services\Grades\FinalGradeService;
use App\Support\DataScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DiaryController extends Controller
{
    use ResolvesPerPage;

    /** @var list<string> */
    private const RELATIONS = [
        'assignment.order',
        'assignment.student',
        'assignment.institution',
        'weeks.schoolConfirmations.user',
        'reviewers.user',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Diary::class);

        /** @var User $user */
        $user = $request->user();

        $query = Diary::query()->with(self::RELATIONS);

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

        $diaries = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return DiaryResource::collection($diaries);
    }

    public function show(Diary $diary): DiaryResource
    {
        $this->authorize('view', $diary);

        return new DiaryResource($diary->load(self::RELATIONS));
    }

    public function update(
        UpdateDiaryRequest $request,
        Diary $diary,
        DiaryService $service,
    ): DiaryResource {
        $this->authorize('update', $diary);

        /** @var User $user */
        $user = $request->user();

        $hasSubmitted = $diary->weeks()
            ->where('status', '!=', DiaryWeekStatus::Draft->value)
            ->exists();

        if ($hasSubmitted && ! $user->can('diaries.manage_past_submission')) {
            abort(Response::HTTP_FORBIDDEN, __('messages.orders.dates_locked_after_submission'));
        }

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
     * @param  Builder<Diary>  $query
     */
    private function scope(Builder $query, User $user): void
    {
        if ($user->can('diaries.view_all')) {
            return;
        }

        $staff = $user->can('orders.view') || $user->can('diaries.manage');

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
