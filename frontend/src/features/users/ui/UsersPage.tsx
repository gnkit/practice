import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { toApiError } from '@/lib/api-error'
import { ReferenceSelect } from '@/features/reference-data/ui/ReferenceSelect'
import { useUser } from '@/features/auth/model/useUser'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { useListUrlState } from '@/shared/hooks/useListUrlState'
import { FiltersBar } from '@/shared/ui/FiltersBar'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { ListSearchInput } from '@/shared/ui/ListSearchInput'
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

  const {
    page,
    setPage,
    perPage,
    setPerPage,
    sort,
    setSort,
    search,
    setSearch,
    query,
    filters,
    setFilter,
    setFilters,
    reset,
  } = useListUrlState({
    filterKeys: [
      'role',
      'status',
      'faculty_id',
      'department_id',
      'program_id',
      'program_group_id',
      'group_id',
      'course',
    ],
    minSearchLength: 2,
  })
  const role = filters.role ?? ''
  const status = filters.status ?? ''
  const facultyId = filters.faculty_id ?? ''
  const departmentId = filters.department_id ?? ''
  const programId = filters.program_id ?? ''
  const programGroupId = filters.program_group_id ?? ''
  const groupId = filters.group_id ?? ''
  const course = filters.course ?? ''

  const [createOpen, setCreateOpen] = useState(false)
  const [editTarget, setEditTarget] = useState<AdminUser | null>(null)
  const [roleTarget, setRoleTarget] = useState<AdminUser | null>(null)
  const [inviteTarget, setInviteTarget] = useState<AdminUser | null>(null)
  const [blockTarget, setBlockTarget] = useState<AdminUser | null>(null)
  const [blockError, setBlockError] = useState<string | null>(null)
  const [resetTarget, setResetTarget] = useState<AdminUser | null>(null)
  const [resetError, setResetError] = useState<string | null>(null)

  const { rows, meta, isLoading, error, refetch } = useUsers({
    page,
    perPage,
    sort: sort || undefined,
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
      sortKey: 'last_name',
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
      className: 'hidden sm:table-cell',
      render: (row) =>
        row.roles.length > 0
          ? row.roles.map((role) => roleLabelByName.get(role) ?? role).join(', ')
          : '—',
    },
    {
      key: 'unit',
      header: t('users.list.unit'),
      className: 'hidden md:table-cell',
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

      <FiltersBar
        onReset={reset}
        resetActive={
          search !== '' ||
          role !== '' ||
          status !== '' ||
          facultyId !== '' ||
          departmentId !== '' ||
          programId !== '' ||
          programGroupId !== '' ||
          groupId !== '' ||
          course !== ''
        }
      >
        <ListSearchInput
          id="users-search"
          label={t('users.list.searchLabel')}
          value={search}
          placeholder={t('users.list.searchPlaceholder')}
          onChange={setSearch}
        />

        <div className="space-y-2">
          <Label htmlFor="users-role">{t('users.field.role')}</Label>
          <Select
            id="users-role"
            value={role}
            onChange={(event) => {
              setFilter('role', event.target.value)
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

        <div className="space-y-2">
          <Label htmlFor="users-status">{t('users.list.status')}</Label>
          <Select
            id="users-status"
            value={status}
            onChange={(event) => {
              setFilter('status', event.target.value)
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

        <ReferenceSelect
          id="users-faculty"
          label={t('users.field.faculty')}
          resource="faculties"
          value={facultyId}
          onChange={(value) => {
            setFilters({
              faculty_id: value,
              department_id: '',
              program_id: '',
              program_group_id: '',
              group_id: '',
            })
          }}
          placeholder={t('common.all')}
        />

        <ReferenceSelect
          id="users-department"
          label={t('users.field.department')}
          resource="departments"
          value={departmentId}
          onChange={(value) => {
            setFilters({
              department_id: value,
              program_id: '',
              program_group_id: '',
              group_id: '',
            })
          }}
          placeholder={t('common.all')}
          filter={{ faculty_id: facultyId || undefined }}
        />

        <ReferenceSelect
          id="users-program"
          label={t('users.field.program')}
          resource="programs"
          value={programId}
          onChange={(value) => {
            setFilters({ program_id: value, program_group_id: '', group_id: '' })
          }}
          placeholder={t('common.all')}
          filter={{ department_id: departmentId || undefined }}
          withCode
        />

        <ReferenceSelect
          id="users-program-group"
          label={t('users.field.programGroup')}
          resource="program-groups"
          value={programGroupId}
          onChange={(value) => {
            setFilter('program_group_id', value)
          }}
          placeholder={t('common.all')}
          filter={{ department_id: departmentId || undefined }}
          withCode
        />

        <ReferenceSelect
          id="users-group"
          label={t('users.field.group')}
          resource="groups"
          value={groupId}
          onChange={(value) => {
            setFilter('group_id', value)
          }}
          placeholder={t('common.all')}
          filter={{ program_id: programId || undefined }}
          withCode
        />

        <div className="space-y-2">
          <Label htmlFor="users-course">{t('users.field.course')}</Label>
          <Select
            id="users-course"
            value={course}
            onChange={(event) => {
              setFilter('course', event.target.value)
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
      </FiltersBar>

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
        perPage={perPage}
        onPerPageChange={setPerPage}
        sort={sort === '' ? 'last_name' : sort}
        onSortChange={setSort}
        emptyAction={
          <Button variant="outline" size="sm" onClick={reset}>
            {t('common.resetFilters')}
          </Button>
        }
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
