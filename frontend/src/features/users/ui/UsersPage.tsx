import { useQueryClient } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { toApiError } from '@/lib/api-error'
import { useUser } from '@/features/auth/model/useUser'
import { roleLabel } from '@/features/auth/model/roles'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import type { AdminUser } from '../api/usersApi'
import { canManageUsers } from '../model/schemas'
import {
  statusLabels,
  useBlockUser,
  useRoleOptions,
  useUnblockUser,
  useUsers,
} from '../model/useUsers'
import { CreateUserDialog } from './CreateUserDialog'
import { EditUserDialog } from './EditUserDialog'
import { InvitationDialog } from './InvitationDialog'
import { RoleDialog } from './RoleDialog'
import { ScopesDialog } from './ScopesDialog'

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

function unitOf(user: AdminUser): string {
  if (user.group) {
    return `Группа ${user.group.code}`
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

  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [role, setRole] = useState('')
  const [status, setStatus] = useState('')

  const [createOpen, setCreateOpen] = useState(false)
  const [editTarget, setEditTarget] = useState<AdminUser | null>(null)
  const [scopesTarget, setScopesTarget] = useState<AdminUser | null>(null)
  const [roleTarget, setRoleTarget] = useState<AdminUser | null>(null)
  const [inviteTarget, setInviteTarget] = useState<AdminUser | null>(null)
  const [blockTarget, setBlockTarget] = useState<AdminUser | null>(null)
  const [blockError, setBlockError] = useState<string | null>(null)

  useEffect(() => {
    const timer = setTimeout(() => {
      setQuery(search)
      setPage(1)
    }, 300)

    return () => clearTimeout(timer)
  }, [search])

  const { rows, meta, isLoading, error, refetch } = useUsers({
    page,
    q: query || undefined,
    role: role || undefined,
    status: status || undefined,
  })

  const roleOptions = useRoleOptions()
  const roleLabelByName = new Map(roleOptions.map((option) => [option.value, option.label]))
  const blockMutation = useBlockUser()
  const unblockMutation = useUnblockUser()

  const columns: DataColumn<AdminUser>[] = [
    {
      key: 'name',
      header: 'Пользователь',
      render: (row) => (
        <div>
          <p className="font-medium">{row.full_name || 'Без имени'}</p>
          <p className="text-xs text-muted-foreground">{row.iin ?? '—'}</p>
        </div>
      ),
    },
    {
      key: 'role',
      header: 'Роль',
      render: (row) => {
        const role = row.roles[0]

        return role ? (roleLabelByName.get(role) ?? roleLabel(role)) : '—'
      },
    },
    {
      key: 'unit',
      header: 'Подразделение',
      render: (row) => unitOf(row),
    },
    {
      key: 'status',
      header: 'Статус',
      render: (row) => (
        <span className={statusBadge(row.status)}>{statusLabels[row.status] ?? row.status}</span>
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
            Изменить
          </Button>
          <Button variant="outline" size="sm" onClick={() => setRoleTarget(row)}>
            Роль
          </Button>
          {row.roles[0] === 'dean' || row.roles[0] === 'department_head' ? (
            <Button variant="outline" size="sm" onClick={() => setScopesTarget(row)}>
              Области
            </Button>
          ) : null}
          <Button variant="outline" size="sm" onClick={() => setInviteTarget(row)}>
            Код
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
              Разблокировать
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
              Блокировать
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
        toast.success('Пользователь разблокирован.')
      } else {
        await blockMutation.mutateAsync(blockTarget.id)
        toast.success('Пользователь заблокирован, сессии завершены.')
      }

      setBlockTarget(null)
      void queryClient.invalidateQueries({ queryKey: ['users'] })
    } catch (blockFailure) {
      setBlockError(toApiError(blockFailure).message)
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Пользователи"
        description="Роли, статусы и коды активации."
        actions={
          canWrite ? (
            <Button onClick={() => setCreateOpen(true)}>Добавить пользователя</Button>
          ) : null
        }
      />

      <div className="flex flex-wrap items-end gap-3">
        <div className="w-full max-w-xs space-y-2">
          <Label htmlFor="users-search">Поиск</Label>
          <Input
            id="users-search"
            value={search}
            placeholder="ФИО, ИИН или email"
            onChange={(event) => setSearch(event.target.value)}
          />
        </div>

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="users-role">Роль</Label>
          <Select
            id="users-role"
            value={role}
            onChange={(event) => {
              setRole(event.target.value)
              setPage(1)
            }}
          >
            <option value="">Все</option>
            {roleOptions.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </Select>
        </div>

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="users-status">Статус</Label>
          <Select
            id="users-status"
            value={status}
            onChange={(event) => {
              setStatus(event.target.value)
              setPage(1)
            }}
          >
            <option value="">Все</option>
            {Object.entries(statusLabels).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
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
        emptyTitle="Пользователей нет"
        emptyDescription="Измените фильтры или добавьте пользователей через импорт."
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
      <ScopesDialog
        key={scopesTarget?.id ?? 'scopes-none'}
        user={scopesTarget}
        onClose={() => setScopesTarget(null)}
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
        title={blockTarget?.status === 'blocked' ? 'Разблокировать?' : 'Заблокировать?'}
        description={
          blockTarget?.status === 'blocked'
            ? 'Пользователь снова сможет войти в систему.'
            : 'Пользователь потеряет доступ, все его сессии будут завершены.'
        }
        confirmLabel={blockTarget?.status === 'blocked' ? 'Разблокировать' : 'Заблокировать'}
        isPending={blockMutation.isPending || unblockMutation.isPending}
        errorMessage={blockError ?? undefined}
        onConfirm={() => {
          void confirmBlock()
        }}
      />
    </div>
  )
}
