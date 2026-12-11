import { useQueryClient } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { toApiError } from '@/lib/api-error'
import type {
  Department,
  Faculty,
  Group,
  Program,
  ProgramGroup,
} from '@/features/reference-data/api/referenceApi'
import { useReferenceList } from '@/features/reference-data/model/useReference'
import { useUser } from '@/features/auth/model/useUser'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import type { AdminUser } from '../api/usersApi'
import { canManageUsers } from '../model/schemas'
import {
  statusLabels,
  useBlockUser,
  useResetUserPassword,
  useRoleOptions,
  useUnblockUser,
  useUsers,
} from '../model/useUsers'
import { CreateUserDialog } from './CreateUserDialog'
import { EditUserDialog } from './EditUserDialog'
import { InvitationDialog } from './InvitationDialog'
import { RoleDialog } from './RoleDialog'

function statusBadge(status: string): string {
  switch (status) {
    case 'active':
      return 'rounded-md bg-emerald-500/10 px-2 py-1 text-xs text-emerald-700 dark:text-emerald-300'
    case 'blocked':
      return 'rounded-md bg-destructive/10 px-2 py-1 text-xs text-destructive'
    default:
      return 'rounded-md bg-amber-500/10 px-2 py-1 text-xs text-amber-700 dark:text-amber-300'
  }
}

function unitOf(user: AdminUser, t: (key: string, options: { code: string }) => string): string {
  if (user.group) {
    return t('users.list.groupUnit', { code: user.group.code })
  }

  if (user.department) {
    return user.department.name
  }

  if (user.faculty) {
    return user.faculty.name
  }

  return '—'
}

export function UsersPage() {
  const { user } = useUser()
  const canWrite = canManageUsers(user?.permissions ?? [])
  const queryClient = useQueryClient()
  const { t } = useTranslation()

  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [role, setRole] = useState('')
  const [status, setStatus] = useState('')
  const [facultyId, setFacultyId] = useState('')
  const [departmentId, setDepartmentId] = useState('')
  const [programId, setProgramId] = useState('')
  const [programGroupId, setProgramGroupId] = useState('')
  const [groupId, setGroupId] = useState('')
  const [course, setCourse] = useState('')

  const [createOpen, setCreateOpen] = useState(false)
  const [editTarget, setEditTarget] = useState<AdminUser | null>(null)
  const [roleTarget, setRoleTarget] = useState<AdminUser | null>(null)
  const [inviteTarget, setInviteTarget] = useState<AdminUser | null>(null)
  const [blockTarget, setBlockTarget] = useState<AdminUser | null>(null)
  const [blockError, setBlockError] = useState<string | null>(null)
  const [resetTarget, setResetTarget] = useState<AdminUser | null>(null)
  const [resetError, setResetError] = useState<string | null>(null)

  useEffect(() => {
    const timer = setTimeout(() => {
      setQuery(search.trim().length >= 2 ? search.trim() : '')
      setPage(1)
    }, 300)

    return () => clearTimeout(timer)
  }, [search])

  const { rows: faculties } = useReferenceList<Faculty>('faculties', { perPage: 100 })
  const dependent = { keepPreviousData: false }
  const { rows: departments } = useReferenceList<Department>(
    'departments',
    { perPage: 100, filter: { faculty_id: facultyId || undefined } },
    dependent,
  )
  const { rows: programs } = useReferenceList<Program>(
    'programs',
    { perPage: 100, filter: { department_id: departmentId || undefined } },
    dependent,
  )
  const { rows: programGroups } = useReferenceList<ProgramGroup>(
    'program-groups',
    { perPage: 100, filter: { department_id: departmentId || undefined } },
    dependent,
  )
  const { rows: groups } = useReferenceList<Group>(
    'groups',
    { perPage: 100, filter: { program_id: programId || undefined } },
    dependent,
  )

  const { rows, meta, isLoading, error, refetch } = useUsers({
    page,
    q: query || undefined,
    role: role || undefined,
    status: status || undefined,
    filter: {
      faculty_id: facultyId || undefined,
      department_id: departmentId || undefined,
      program_id: programId || undefined,
      program_group_id: programGroupId || undefined,
      group_id: groupId || undefined,
      course: course || undefined,
    },
  })

  const roleOptions = useRoleOptions()
  const roleLabelByName = new Map(roleOptions.map((option) => [option.value, option.label]))
  const blockMutation = useBlockUser()
  const unblockMutation = useUnblockUser()
  const resetMutation = useResetUserPassword()

  const columns: DataColumn<AdminUser>[] = [
    {
      key: 'name',
      header: t('users.list.user'),
      render: (row) => (
        <div>
          <p className="font-medium">{row.full_name || t('users.list.noName')}</p>
          <p className="text-xs text-muted-foreground">{row.iin ?? '—'}</p>
        </div>
      ),
    },
    {
      key: 'role',
      header: t('users.list.role'),
      render: (row) =>
        row.roles.length > 0
          ? row.roles.map((role) => roleLabelByName.get(role) ?? role).join(', ')
          : '—',
    },
    {
      key: 'unit',
      header: t('users.list.unit'),
      render: (row) => unitOf(row, t),
    },
    {
      key: 'status',
      header: t('users.list.status'),
      render: (row) => (
        <span className={statusBadge(row.status)}>{statusLabels(t)[row.status] ?? row.status}</span>
      ),
    },
  ]

  if (canWrite) {
    columns.push({
      key: 'actions',
      header: '',
      className: 'text-right',
      render: (row) => (
        <div className="flex flex-wrap justify-end gap-2">
          <Button variant="outline" size="sm" onClick={() => setEditTarget(row)}>
            {t('users.list.edit')}
          </Button>
          <Button variant="outline" size="sm" onClick={() => setRoleTarget(row)}>
            {t('users.list.roleAction')}
          </Button>
          <Button variant="outline" size="sm" onClick={() => setInviteTarget(row)}>
            {t('users.list.inviteAction')}
          </Button>
          <Button
            variant="outline"
            size="sm"
            onClick={() => {
              setResetError(null)
              setResetTarget(row)
            }}
          >
            {t('users.list.resetAction')}
          </Button>
          {row.status === 'blocked' ? (
            <Button
              variant="ghost"
              size="sm"
              onClick={() => {
                setBlockError(null)
                setBlockTarget(row)
              }}
            >
              {t('users.list.unblock')}
            </Button>
          ) : (
            <Button
              variant="ghost"
              size="sm"
              onClick={() => {
                setBlockError(null)
                setBlockTarget(row)
              }}
            >
              {t('users.list.block')}
            </Button>
          )}
        </div>
      ),
    })
  }

  const confirmBlock = async () => {
    if (!blockTarget) {
      return
    }

    setBlockError(null)
    const blocked = blockTarget.status === 'blocked'

    try {
      if (blocked) {
        await unblockMutation.mutateAsync(blockTarget.id)
        toast.success(t('users.list.unblockedToast'))
      } else {
        await blockMutation.mutateAsync(blockTarget.id)
        toast.success(t('users.list.blockedToast'))
      }

      setBlockTarget(null)
      void queryClient.invalidateQueries({ queryKey: ['users'] })
    } catch (blockFailure) {
      setBlockError(toApiError(blockFailure).message)
    }
  }

  const confirmReset = async () => {
    if (!resetTarget) {
      return
    }

    setResetError(null)

    try {
      await resetMutation.mutateAsync(resetTarget.id)
      toast.success(t('users.list.resetToast'))
      setResetTarget(null)
    } catch (resetFailure) {
      setResetError(toApiError(resetFailure).message)
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title={t('users.list.title')}
        description={t('users.list.description')}
        actions={
          canWrite ? (
            <Button onClick={() => setCreateOpen(true)}>{t('users.list.add')}</Button>
          ) : null
        }
      />

      <div className="flex flex-wrap items-end gap-3">
        <div className="w-full max-w-xs space-y-2">
          <Label htmlFor="users-search">{t('users.list.searchLabel')}</Label>
          <Input
            id="users-search"
            value={search}
            placeholder={t('users.list.searchPlaceholder')}
            onChange={(event) => setSearch(event.target.value)}
          />
        </div>

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="users-role">{t('users.field.role')}</Label>
          <Select
            id="users-role"
            value={role}
            onChange={(event) => {
              setRole(event.target.value)
              setPage(1)
            }}
          >
            <option value="">{t('common.all')}</option>
            {roleOptions.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </Select>
        </div>

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="users-status">{t('users.list.status')}</Label>
          <Select
            id="users-status"
            value={status}
            onChange={(event) => {
              setStatus(event.target.value)
              setPage(1)
            }}
          >
            <option value="">{t('common.all')}</option>
            {Object.entries(statusLabels(t)).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </Select>
        </div>

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="users-faculty">{t('users.field.faculty')}</Label>
          <Select
            id="users-faculty"
            value={facultyId}
            onChange={(event) => {
              setFacultyId(event.target.value)
              setDepartmentId('')
              setProgramId('')
              setProgramGroupId('')
              setGroupId('')
              setPage(1)
            }}
          >
            <option value="">{t('common.all')}</option>
            {faculties.map((faculty) => (
              <option key={faculty.id} value={faculty.id}>
                {faculty.name}
              </option>
            ))}
          </Select>
        </div>

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="users-department">{t('users.field.department')}</Label>
          <Select
            id="users-department"
            value={departmentId}
            onChange={(event) => {
              setDepartmentId(event.target.value)
              setProgramId('')
              setProgramGroupId('')
              setGroupId('')
              setPage(1)
            }}
          >
            <option value="">{t('common.all')}</option>
            {departments.map((department) => (
              <option key={department.id} value={department.id}>
                {department.name}
              </option>
            ))}
          </Select>
        </div>

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="users-program">{t('users.field.program')}</Label>
          <Select
            id="users-program"
            value={programId}
            onChange={(event) => {
              setProgramId(event.target.value)
              setProgramGroupId('')
              setGroupId('')
              setPage(1)
            }}
          >
            <option value="">{t('common.all')}</option>
            {programs.map((program) => (
              <option key={program.id} value={program.id}>
                {program.code} · {program.name}
              </option>
            ))}
          </Select>
        </div>

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="users-program-group">{t('users.field.programGroup')}</Label>
          <Select
            id="users-program-group"
            value={programGroupId}
            onChange={(event) => {
              setProgramGroupId(event.target.value)
              setPage(1)
            }}
          >
            <option value="">{t('common.all')}</option>
            {programGroups.map((programGroup) => (
              <option key={programGroup.id} value={programGroup.id}>
                {programGroup.code} · {programGroup.name}
              </option>
            ))}
          </Select>
        </div>

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="users-group">{t('users.field.group')}</Label>
          <Select
            id="users-group"
            value={groupId}
            onChange={(event) => {
              setGroupId(event.target.value)
              setPage(1)
            }}
          >
            <option value="">{t('common.all')}</option>
            {groups.map((group) => (
              <option key={group.id} value={group.id}>
                {group.code}
              </option>
            ))}
          </Select>
        </div>

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="users-course">{t('users.field.course')}</Label>
          <Select
            id="users-course"
            value={course}
            onChange={(event) => {
              setCourse(event.target.value)
              setPage(1)
            }}
          >
            <option value="">{t('common.all')}</option>
            {[1, 2, 3, 4, 5, 6].map((value) => (
              <option key={value} value={value}>
                {value}
              </option>
            ))}
          </Select>
        </div>
      </div>

      <DataTable<AdminUser>
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        error={error?.message ?? null}
        meta={meta}
        onPageChange={setPage}
        onRetry={() => {
          void refetch()
        }}
        emptyTitle={t('users.list.emptyTitle')}
        emptyDescription={t('users.list.emptyDescription')}
      />

      <CreateUserDialog
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        onCreated={(created) => {
          setCreateOpen(false)
          setInviteTarget(created)
        }}
      />
      <EditUserDialog
        key={editTarget?.id ?? 'edit-none'}
        user={editTarget}
        onClose={() => setEditTarget(null)}
      />
      <RoleDialog
        key={roleTarget?.id ?? 'role-none'}
        user={roleTarget}
        onClose={() => setRoleTarget(null)}
      />
      <InvitationDialog
        key={inviteTarget?.id ?? 'invite-none'}
        user={inviteTarget}
        onClose={() => setInviteTarget(null)}
      />

      <ConfirmDialog
        open={blockTarget !== null}
        onOpenChange={(open) => {
          if (!open) {
            setBlockTarget(null)
            setBlockError(null)
          }
        }}
        title={
          blockTarget?.status === 'blocked'
            ? t('users.list.unblockTitle')
            : t('users.list.blockTitle')
        }
        description={
          blockTarget?.status === 'blocked'
            ? t('users.list.unblockDescription')
            : t('users.list.blockDescription')
        }
        confirmLabel={
          blockTarget?.status === 'blocked' ? t('users.list.unblock') : t('users.list.block')
        }
        isPending={blockMutation.isPending || unblockMutation.isPending}
        errorMessage={blockError ?? undefined}
        onConfirm={() => {
          void confirmBlock()
        }}
      />

      <ConfirmDialog
        open={resetTarget !== null}
        onOpenChange={(open) => {
          if (!open) {
            setResetTarget(null)
            setResetError(null)
          }
        }}
        title={t('users.list.resetTitle')}
        description={t('users.list.resetDescription', { name: resetTarget?.full_name ?? '' })}
        confirmLabel={t('users.list.resetAction')}
        isPending={resetMutation.isPending}
        errorMessage={resetError ?? undefined}
        onConfirm={() => {
          void confirmReset()
        }}
      />
    </div>
  )
}
