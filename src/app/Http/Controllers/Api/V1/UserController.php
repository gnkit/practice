<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Requests\Users\UpdateUserRolesRequest;
use App\Http\Requests\Users\UserIndexRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Users\UserAdminService;
use App\Services\Users\UserRoleService;
use App\Support\DataScope;
use App\Support\FormulaCell;
use App\Support\SearchTerm;
use App\Support\UserPlacement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    /** @var list<string> */
    private const RELATIONS = [
        'roles',
        'group.program.department.faculty',
        'program.programGroup',
        'programGroup',
        'program.department.faculty',
        'department.faculty',
        'faculty',
        'institution',
    ];

    public function index(UserIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $query = $this->filteredQuery($request)->with(self::RELATIONS);

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');
        $column = in_array($column, ['last_name', 'created_at'], true) ? $column : 'last_name';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $users = $query
            ->orderBy($column, $direction)
            ->orderBy('id')
            ->paginate($request->integer('per_page') ?: 20);

        return UserResource::collection($users);
    }

    /**
     * CSV export of the current filter. The activation report is the main use
     * (`filter[activation]=pending`), but staff can export any scoped list.
     */
    public function export(UserIndexRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('viewAny', User::class);

        $query = $this->filteredQuery($request)
            ->with('roles')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id');

        /** @var User $actor */
        $actor = $request->user();

        $filters = $request->validated('filter');
        $isActivationReport = is_array($filters)
            && ($filters['activation'] ?? null) === 'pending';

        $audit->log($actor, $isActivationReport
            ? 'users.activation_report_exported'
            : 'users.exported', $actor, [], [
                'filter' => $filters,
            ]);

        return response()->streamDownload(
            function () use ($query): void {
                $stream = fopen('php://output', 'w');

                if ($stream === false) {
                    return;
                }

                fputcsv($stream, [
                    'iin',
                    'last_name',
                    'first_name',
                    'middle_name',
                    'email',
                    'roles',
                    'status',
                    'must_change_password',
                    'last_login_at',
                    'password_changed_at',
                ], ',', '"', '');

                $query->chunk(500, static function (Collection $users) use ($stream): void {
                    /** @var User $user */
                    foreach ($users as $user) {
                        fputcsv($stream, array_map(
                            static fn (?string $cell): ?string => $cell === null ? null : FormulaCell::escape($cell),
                            [
                                $user->iin,
                                $user->last_name,
                                $user->first_name,
                                $user->middle_name,
                                $user->email,
                                $user->getRoleNames()->implode(','),
                                $user->status->value,
                                $user->must_change_password ? '1' : '0',
                                $user->last_login_at?->toIso8601String(),
                                $user->password_changed_at?->toIso8601String(),
                            ],
                        ), ',', '"', '');
                    }
                });

                fclose($stream);
            },
            'users-'.now()->format('Ymd-His').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    /**
     * @return Builder<User>
     */
    private function filteredQuery(UserIndexRequest $request): Builder
    {
        $query = User::query();

        /** @var User $viewer */
        $viewer = $request->user();
        DataScope::applyToUsers($query, $viewer);

        $search = $request->string('q')->toString();
        $pattern = SearchTerm::pattern($search);
        if ($pattern !== null) {
            $query->whereAny(
                ['last_name', 'first_name', 'middle_name', 'iin', 'email'],
                'like',
                $pattern,
            );
        }

        $role = $request->string('filter.role')->toString();
        if ($role !== '') {
            $query->role($role);
        }

        $status = $request->string('filter.status')->toString();
        if ($status !== '') {
            $query->where('status', $status);
        }

        $activation = $request->string('filter.activation')->toString();
        if ($activation === 'pending') {
            $query->where(static function (Builder $query): void {
                $query->where('must_change_password', true)
                    ->orWhereNull('password_changed_at');
            });
        }

        $facultyFilter = $request->integer('filter.faculty_id');
        if ($facultyFilter > 0) {
            UserPlacement::whereFaculty($query, [$facultyFilter]);
        }

        $departmentFilter = $request->integer('filter.department_id');
        if ($departmentFilter > 0) {
            UserPlacement::whereDepartment($query, [$departmentFilter]);
        }

        $programFilter = $request->integer('filter.program_id');
        if ($programFilter > 0) {
            $query->where('program_id', $programFilter);
        }

        $programGroupFilter = $request->integer('filter.program_group_id');
        if ($programGroupFilter > 0) {
            $query->where('program_group_id', $programGroupFilter);
        }

        $groupFilter = $request->integer('filter.group_id');
        if ($groupFilter > 0) {
            $query->where('group_id', $groupFilter);
        }

        $courseFilter = $request->integer('filter.course');
        if ($courseFilter > 0) {
            $query->where('course', $courseFilter);
        }

        return $query;
    }

    public function store(
        StoreUserRequest $request,
        UserAdminService $service,
    ): JsonResponse {
        $data = $request->validated();

        /** @var list<string> $roles */
        $roles = array_values($data['roles']);

        /** @var User $actor */
        $actor = $request->user();

        $user = $service->create($data, $roles, $actor);

        return (new UserResource($user->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(User $user): UserResource
    {
        $this->authorize('view', $user);

        return new UserResource($user->load(self::RELATIONS));
    }

    public function update(
        UpdateUserRequest $request,
        User $user,
        UserAdminService $service,
    ): UserResource {
        /** @var User $actor */
        $actor = $request->user();

        $user = $service->update($user, $request->validated(), $actor);

        return new UserResource($user->load(self::RELATIONS));
    }

    public function updateRoles(
        UpdateUserRolesRequest $request,
        User $user,
        UserRoleService $service,
    ): UserResource {
        $data = $request->validated();

        /** @var list<string> $roles */
        $roles = $data['roles'];
        /** @var User $actor */
        $actor = $request->user();

        $service->sync(
            $actor,
            $user,
            $roles,
            (string) $data['reason'],
            $request->boolean('confirm'),
        );

        return new UserResource($user->refresh()->load(self::RELATIONS));
    }

    public function block(Request $request, User $user, UserAdminService $service): UserResource
    {
        $this->authorize('block', $user);

        /** @var User $actor */
        $actor = $request->user();

        $service->block($user, $actor);

        return new UserResource($user->refresh()->load(self::RELATIONS));
    }

    public function unblock(Request $request, User $user, UserAdminService $service): UserResource
    {
        $this->authorize('block', $user);

        /** @var User $actor */
        $actor = $request->user();

        $service->unblock($user, $actor);

        return new UserResource($user->refresh()->load(self::RELATIONS));
    }

    public function resetPassword(
        Request $request,
        User $user,
        UserAdminService $service,
    ): JsonResponse {
        $this->authorize('resetPassword', $user);

        /** @var User $actor */
        $actor = $request->user();

        $service->resetPassword($user, $actor);

        return response()->json([
            'message' => __('messages.users.password_reset'),
        ]);
    }
}
