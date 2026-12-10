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
use App\Services\Auth\AccountInvitationService;
use App\Services\Users\UserRoleService;
use App\Support\DataScope;
use App\Support\Rbac\RoleCompatibility;
use App\Support\UserPlacement;
use App\Support\UserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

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

    /** @var list<string> */
    private const PROFILE_FIELDS = [
        'last_name',
        'first_name',
        'middle_name',
        'email',
        'faculty_id',
        'department_id',
        'program_id',
        'program_group_id',
        'group_id',
        'institution_id',
        'course',
    ];

    public function index(UserIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $query = User::query()->with(self::RELATIONS);

        /** @var User $viewer */
        $viewer = $request->user();
        DataScope::applyToUsers($query, $viewer);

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

    public function store(
        StoreUserRequest $request,
        AuditLogger $audit,
        RoleCompatibility $compatibility,
    ): JsonResponse {
        $data = $request->validated();

        /** @var list<string> $roles */
        $roles = array_values($data['roles']);
        sort($roles);
        unset($data['roles']);

        $compatibility->assertRoleSet($roles);

        $data['name'] = trim(implode(' ', array_filter([
            $data['last_name'] ?? null,
            $data['first_name'] ?? null,
            $data['middle_name'] ?? null,
        ])));

        /** @var User $user */
        $user = DB::transaction(function () use ($data, $roles, $request, $audit): User {
            $user = User::query()->create($data);
            $user->forceFill([
                'status' => 'pending',
                'auth_provider' => 'local',
                'must_change_password' => false,
            ])->save();
            $user->syncRoles($roles);

            $audit->log($request->user(), 'user.created', $user, [], [
                'roles' => $roles,
                'iin' => $data['iin'],
            ]);

            return $user;
        });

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

        DB::transaction(function () use ($user, $data, $before, $request, $audit): void {
            $user->update($data);

            $audit->log(
                $request->user(),
                'user.profile_updated',
                $user,
                $before,
                $user->only(self::PROFILE_FIELDS),
            );
        });

        return new UserResource($user->refresh()->load(self::RELATIONS));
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

    public function block(
        User $user,
        AuditLogger $audit,
        AccountInvitationService $invitations,
    ): UserResource|JsonResponse {
        $this->authorize('block', $user);

        if ($user->status === 'blocked') {
            return response()->json([
                'message' => __('messages.users.already_blocked'),
                'code' => 'already_blocked',
            ], Response::HTTP_CONFLICT);
        }

        $previous = $user->status;
        $actor = request()->user();

        DB::transaction(function () use ($user, $audit, $invitations, $previous, $actor): void {
            $user->forceFill(['status' => 'blocked'])->save();
            UserSessions::revoke($user);
            $invitations->revokeAll($user, $actor instanceof User ? $actor : null, 'blocked');

            $audit->log(
                $actor instanceof User ? $actor : null,
                'user.blocked',
                $user,
                ['status' => $previous],
                ['status' => 'blocked'],
            );
        });

        return new UserResource($user->refresh()->load(self::RELATIONS));
    }

    public function unblock(User $user, AuditLogger $audit): UserResource|JsonResponse
    {
        $this->authorize('block', $user);

        if ($user->status !== 'blocked') {
            return response()->json([
                'message' => __('messages.users.not_blocked'),
                'code' => 'not_blocked',
            ], Response::HTTP_CONFLICT);
        }

        $status = $user->password === null ? 'pending' : 'active';
        $actor = request()->user();

        DB::transaction(function () use ($user, $audit, $status, $actor): void {
            $user->forceFill(['status' => $status])->save();

            $audit->log(
                $actor instanceof User ? $actor : null,
                'user.unblocked',
                $user,
                ['status' => 'blocked'],
                ['status' => $status],
            );
        });

        return new UserResource($user->refresh()->load(self::RELATIONS));
    }
}
