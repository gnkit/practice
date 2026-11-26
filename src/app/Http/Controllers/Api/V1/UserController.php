<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\ChangeUserRoleRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Requests\Users\UpdateUserScopesRequest;
use App\Http\Requests\Users\UserIndexRequest;
use App\Http\Resources\UserResource;
use App\Models\Assignment;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\UserAccess;
use App\Support\UserPlacement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    /** @var list<string> */
    private const RELATIONS = [
        'roles.permissions',
        'group.program.department.faculty',
        'department.faculty',
        'faculty',
        'scopes',
    ];

    /** @var list<string> */
    private const PROFILE_FIELDS = [
        'last_name',
        'first_name',
        'middle_name',
        'email',
        'faculty_id',
        'department_id',
        'group_id',
    ];

    public function index(UserIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $query = User::query()->with(self::RELATIONS);

        /** @var User $viewer */
        $viewer = $request->user();
        UserAccess::applyScope($query, $viewer);

        $search = $request->string('q')->toString();
        if ($search !== '') {
            $query->whereAny(
                ['last_name', 'first_name', 'middle_name', 'iin', 'email'],
                'like',
                "%{$search}%",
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

        $facultyFilter = $request->integer('filter.faculty_id');
        if ($facultyFilter > 0) {
            UserPlacement::whereFaculty($query, [$facultyFilter]);
        }

        $departmentFilter = $request->integer('filter.department_id');
        if ($departmentFilter > 0) {
            UserPlacement::whereDepartment($query, [$departmentFilter]);
        }

        $groupFilter = $request->integer('filter.group_id');
        if ($groupFilter > 0) {
            $query->where('group_id', $groupFilter);
        }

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

    public function store(StoreUserRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        /** @var string $role */
        $role = $data['role'];
        unset($data['role']);

        $data['name'] = trim(implode(' ', array_filter([
            $data['last_name'] ?? null,
            $data['first_name'] ?? null,
            $data['middle_name'] ?? null,
        ])));
        $data['status'] = 'pending';
        $data['auth_provider'] = 'local';
        $data['must_change_password'] = false;

        $user = User::query()->create($data);
        $user->assignRole($role);

        $audit->log($request->user(), 'user.created', $user, [], [
            'role' => $role,
            'iin' => $data['iin'],
        ]);

        return (new UserResource($user->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(User $user): UserResource
    {
        $this->authorize('view', $user);

        return new UserResource($user->load(self::RELATIONS));
    }

    public function update(UpdateUserRequest $request, User $user, AuditLogger $audit): UserResource
    {
        $data = $request->validated();
        $before = $user->only(self::PROFILE_FIELDS);

        $data['name'] = trim(implode(' ', array_filter([
            array_key_exists('last_name', $data) ? $data['last_name'] : $user->last_name,
            array_key_exists('first_name', $data) ? $data['first_name'] : $user->first_name,
            array_key_exists('middle_name', $data) ? $data['middle_name'] : $user->middle_name,
        ])));

        $user->update($data);

        $audit->log(
            $request->user(),
            'user.profile_updated',
            $user,
            $before,
            $user->only(self::PROFILE_FIELDS),
        );

        return new UserResource($user->refresh()->load(self::RELATIONS));
    }

    public function updateScopes(
        UpdateUserScopesRequest $request,
        User $user,
        AuditLogger $audit,
    ): UserResource|JsonResponse {
        if (! $this->roleCanBeScoped($user)) {
            return response()->json([
                'message' => 'Области видимости доступны роли, которая видит пользователей только в своей области.',
                'code' => 'scopes_not_applicable',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        /** @var list<array{scope_type: string, scope_id: int}> $scopes */
        $scopes = $request->validated('scopes');
        $unique = [];

        foreach ($scopes as $scope) {
            $id = (int) $scope['scope_id'];
            $type = (string) $scope['scope_type'];

            $exists = $type === 'faculty'
                ? Faculty::query()->whereKey($id)->exists()
                : Department::query()->whereKey($id)->exists();

            if (! $exists) {
                return response()->json([
                    'message' => 'Запись области видимости не найдена.',
                    'errors' => ['scopes' => ['Запись области видимости не найдена.']],
                    'code' => 'validation_error',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $unique[$type.':'.$id] = ['scope_type' => $type, 'scope_id' => $id];
        }

        $before = $user->scopes()->get(['scope_type', 'scope_id'])
            ->map(static fn ($scope): string => $scope->scope_type.':'.$scope->scope_id)
            ->values()
            ->all();

        DB::transaction(function () use ($user, $unique): void {
            $user->scopes()->delete();

            foreach ($unique as $scope) {
                $user->scopes()->create($scope);
            }
        });

        $audit->log(
            $request->user(),
            'user.scopes_updated',
            $user,
            ['scopes' => $before],
            ['scopes' => array_keys($unique)],
        );

        return new UserResource($user->refresh()->load(self::RELATIONS));
    }

    public function changeRole(
        ChangeUserRoleRequest $request,
        User $user,
        AuditLogger $audit,
    ): UserResource|JsonResponse {
        $data = $request->validated();
        /** @var string $newRole */
        $newRole = $data['role'];
        $currentRole = $user->getRoleNames()->first();

        if ($currentRole === $newRole) {
            return response()->json([
                'message' => 'У пользователя уже эта роль.',
                'code' => 'role_unchanged',
            ], Response::HTTP_CONFLICT);
        }

        $activeAssignments = 0;

        if ($currentRole === 'student' && $newRole !== 'student') {
            $activeAssignments = Assignment::query()
                ->where('student_id', $user->id)
                ->where(function (Builder $query): void {
                    $query->whereDoesntHave('diary')
                        ->orWhereHas('diary', fn (Builder $diary) => $diary->whereNull('final_grade'));
                })
                ->count();

            if ($activeAssignments > 0 && ! $request->boolean('confirm')) {
                return response()->json([
                    'message' => 'У студента есть незавершённые практики. Подтвердите смену роли.',
                    'code' => 'active_practices',
                    'active_assignments' => $activeAssignments,
                ], Response::HTTP_CONFLICT);
            }
        }

        $user->syncRoles([$newRole]);

        if ($newRole !== 'student') {
            $user->forceFill(['group_id' => null])->save();
        }

        $this->revokeSessions($user);

        $audit->log(
            $request->user(),
            'user.role_changed',
            $user,
            ['role' => $currentRole],
            [
                'role' => $newRole,
                'reason' => $data['reason'],
                'active_assignments' => $activeAssignments,
                'confirmed' => $request->boolean('confirm'),
            ],
        );

        return new UserResource($user->refresh()->load(self::RELATIONS));
    }

    public function block(User $user, AuditLogger $audit): UserResource|JsonResponse
    {
        $this->authorize('block', $user);

        if ($user->status === 'blocked') {
            return response()->json([
                'message' => 'Пользователь уже заблокирован.',
                'code' => 'already_blocked',
            ], Response::HTTP_CONFLICT);
        }

        $previous = $user->status;
        $user->forceFill(['status' => 'blocked'])->save();
        $this->revokeSessions($user);

        $audit->log(request()->user(), 'user.blocked', $user, ['status' => $previous], ['status' => 'blocked']);

        return new UserResource($user->refresh()->load(self::RELATIONS));
    }

    public function unblock(User $user, AuditLogger $audit): UserResource|JsonResponse
    {
        $this->authorize('block', $user);

        if ($user->status !== 'blocked') {
            return response()->json([
                'message' => 'Пользователь не заблокирован.',
                'code' => 'not_blocked',
            ], Response::HTTP_CONFLICT);
        }

        $status = $user->password === null ? 'pending' : 'active';
        $user->forceFill(['status' => $status])->save();

        $audit->log(request()->user(), 'user.unblocked', $user, ['status' => 'blocked'], ['status' => $status]);

        return new UserResource($user->refresh()->load(self::RELATIONS));
    }

    /**
     * Scopes only make sense for a role that sees users but not everyone.
     */
    private function roleCanBeScoped(User $user): bool
    {
        $roleName = $user->getRoleNames()->first();

        if ($roleName === null) {
            return false;
        }

        $role = Role::findByName($roleName, 'web');

        return $role->hasPermissionTo('users.view', 'web')
            && ! $role->hasPermissionTo('users.view_all', 'web');
    }

    private function revokeSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->tokens()->delete();
    }
}
