import { Fragment, useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Spinner } from '@/components/ui/spinner'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { PERMISSIONS } from '@/lib/permissions'
import { toApiError } from '@/lib/api-error'
import { cn } from '@/lib/utils'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { PageHeader } from '@/shared/ui/PageHeader'
import { samePermissions, togglePermission, type Role } from '../api/rolesApi'
import { permissionMatrixState } from '../model/matrix'
import { useDeleteRole, usePermissionCatalog, useRoles, useSaveMatrix } from '../model/useRoles'
import { RoleDialog } from './RoleDialog'

export function RolesPage() {
  const { user } = useUser()
  const canManage = can(user?.permissions ?? [], PERMISSIONS.rolesManage)
  const { t } = useTranslation()

  const { roles, isLoading, error, refetch } = useRoles()
  const { groups } = usePermissionCatalog()

  // Keep the administrator column first in the matrix, regardless of API order.
  const orderedRoles = useMemo(
    () =>
      [...roles].sort((left, right) => {
        if (left.name === 'admin') return -1
        if (right.name === 'admin') return 1
        return 0
      }),
    [roles],
  )

  const saveMutation = useSaveMatrix()
  const deleteMutation = useDeleteRole()

  const [changes, setChanges] = useState<Record<string, string[]>>({})
  const [saveError, setSaveError] = useState<string | null>(null)

  const [dialogOpen, setDialogOpen] = useState(false)
  const [editing, setEditing] = useState<Role | null>(null)
  const [deleting, setDeleting] = useState<Role | null>(null)
  const [deleteError, setDeleteError] = useState<string | null>(null)

  const permissionsFor = (role: Role): string[] => changes[role.name] ?? role.permissions

  const changedRoles = Object.entries(changes).filter(([name, permissions]) => {
    const role = roles.find((item) => item.name === name)

    return role !== undefined && !samePermissions(role.permissions, permissions)
  })

  const hasLegacyPermissions = roles.some((role) =>
    groups.some((group) =>
      group.permissions.some(
        (permission) =>
          permissionMatrixState(role, permission.name, permissionsFor(role)) === 'legacy',
      ),
    ),
  )

  const toggle = (role: Role, permission: string) => {
    if (role.name === 'admin') {
      return
    }

    const current = permissionsFor(role)
    const state = permissionMatrixState(role, permission, current)

    // `locked` cannot be granted at all; `legacy` can only be removed (092).
    if (state === 'locked') {
      return
    }

    setChanges((previous) => ({
      ...previous,
      [role.name]: togglePermission(previous[role.name] ?? role.permissions, permission),
    }))
  }

  const save = async () => {
    setSaveError(null)

    const matrix: Record<string, string[]> = {}

    for (const [name, permissions] of changedRoles) {
      matrix[name] = permissions
    }

    try {
      await saveMutation.mutateAsync(matrix)
      setChanges({})
      toast.success(t('roles.page.matrixSaved'))
    } catch (saveFailure) {
      setSaveError(toApiError(saveFailure).message)
    }
  }

  const confirmDelete = async () => {
    if (!deleting) {
      return
    }

    setDeleteError(null)

    try {
      await deleteMutation.mutateAsync(deleting.id)
      toast.success(t('roles.page.roleDeleted'))
      setDeleting(null)
    } catch (deleteFailure) {
      setDeleteError(toApiError(deleteFailure).message)
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title={t('nav.roles')}
        description={t('roles.page.description')}
        actions={
          canManage ? (
            <Button
              onClick={() => {
                setEditing(null)
                setDialogOpen(true)
              }}
            >
              {t('roles.page.add')}
            </Button>
          ) : null
        }
      />

      {error ? (
        <Alert variant="destructive">
          <div className="flex items-center justify-between gap-3">
            <span>{error.message}</span>
            <Button
              variant="outline"
              size="sm"
              onClick={() => {
                void refetch()
              }}
            >
              {t('common.retry')}
            </Button>
          </div>
        </Alert>
      ) : null}

      {saveError ? <Alert variant="destructive">{saveError}</Alert> : null}

      {hasLegacyPermissions ? (
        <Alert variant="warning">{t('roles.matrix.legacyWarning')}</Alert>
      ) : null}

      {changedRoles.length > 0 ? (
        <Alert>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <span>{t('roles.matrix.unsaved', { count: changedRoles.length })}</span>
            <div className="flex gap-2">
              <Button variant="outline" size="sm" onClick={() => setChanges({})}>
                {t('roles.matrix.reset')}
              </Button>
              <Button size="sm" disabled={saveMutation.isPending} onClick={() => void save()}>
                {saveMutation.isPending ? <Spinner /> : null}
                {t('common.save')}
              </Button>
            </div>
          </div>
        </Alert>
      ) : null}

      <Card>
        <CardHeader>
          <CardTitle>{t('roles.matrix.title')}</CardTitle>
          <CardDescription>
            {t('roles.matrix.descriptionStart')}
            <span className="whitespace-nowrap"> {t('roles.matrix.permissionName')} </span>
            {t('roles.matrix.descriptionEnd')}
          </CardDescription>
          <CardDescription className="text-xs">{t('roles.matrix.legend')}</CardDescription>
        </CardHeader>
        <CardContent>
          {isLoading ? (
            <div className="flex items-center gap-2 py-8 text-sm text-muted-foreground">
              <Spinner />
              {t('common.loadingEllipsis')}
            </div>
          ) : (
            <div className="overflow-x-auto" tabIndex={0}>
              <Table>
                <TableHeader>
                  <TableRow className="hover:bg-transparent">
                    <TableHead className="sticky left-0 z-10 w-72 min-w-72 bg-background align-top pt-4 normal-case tracking-normal">
                      {t('roles.matrix.permission')}
                    </TableHead>

                    {orderedRoles.map((role) => (
                      <TableHead
                        key={role.name}
                        className="min-w-44 max-w-48 align-top text-center normal-case tracking-normal"
                      >
                        <div className="flex flex-col items-center gap-1 py-2">
                          <span className="text-sm font-semibold text-foreground">
                            {role.label}
                          </span>
                          <span className="break-all font-mono text-[11px] text-muted-foreground">
                            {role.name}
                          </span>
                          <span className="text-[11px] text-muted-foreground">
                            {t('roles.matrix.usersCount', { count: role.users_count })}
                          </span>
                          {role.is_system ? (
                            <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] uppercase tracking-wide text-muted-foreground">
                              {t('roles.matrix.system')}
                            </span>
                          ) : null}

                          {canManage && !role.is_system ? (
                            <span className="flex flex-col items-center gap-1 pt-1">
                              <button
                                type="button"
                                className="text-[11px] underline text-muted-foreground hover:text-foreground"
                                onClick={() => {
                                  setEditing(role)
                                  setDialogOpen(true)
                                }}
                              >
                                {t('roles.matrix.rename')}
                              </button>
                              <button
                                type="button"
                                className="text-[11px] underline text-destructive"
                                onClick={() => {
                                  setDeleteError(null)
                                  setDeleting(role)
                                }}
                              >
                                {t('common.delete')}
                              </button>
                            </span>
                          ) : null}
                        </div>
                      </TableHead>
                    ))}
                  </TableRow>
                </TableHeader>

                <TableBody>
                  {groups.map((group) => (
                    <Fragment key={group.key}>
                      <TableRow className="bg-muted/60 hover:bg-muted/60">
                        <TableCell
                          className="sticky left-0 z-10 bg-muted/60 font-medium"
                          colSpan={orderedRoles.length + 1}
                        >
                          {group.label}
                        </TableCell>
                      </TableRow>

                      {group.permissions.map((permission) => (
                        <TableRow key={permission.name}>
                          <TableCell className="sticky left-0 z-10 w-72 min-w-72 bg-background">
                            <div className="text-sm leading-snug">{permission.label}</div>
                            <div className="break-all font-mono text-[11px] text-muted-foreground">
                              {permission.name}
                            </div>
                          </TableCell>

                          {orderedRoles.map((role) => {
                            const state = permissionMatrixState(
                              role,
                              permission.name,
                              permissionsFor(role),
                            )
                            const isAdmin = role.name === 'admin'
                            const disabled = !canManage || isAdmin || state === 'locked'
                            const hint =
                              state === 'locked'
                                ? t('roles.matrix.notGrantable')
                                : state === 'legacy'
                                  ? t('roles.matrix.legacyPermission')
                                  : isAdmin
                                    ? t('roles.matrix.adminLocked')
                                    : null
                            const hintId = `matrix-hint-${role.name}-${permission.name}`

                            return (
                              <TableCell
                                key={`${role.name}-${permission.name}`}
                                className="text-center"
                              >
                                <input
                                  type="checkbox"
                                  className={cn(
                                    'size-4 align-middle',
                                    state === 'locked' && 'cursor-not-allowed opacity-40',
                                  )}
                                  aria-label={`${role.label}: ${permission.label}`}
                                  aria-describedby={hint ? hintId : undefined}
                                  checked={permissionsFor(role).includes(permission.name)}
                                  disabled={disabled}
                                  title={hint ?? undefined}
                                  onChange={() => toggle(role, permission.name)}
                                />
                                {hint ? (
                                  <span id={hintId} className="sr-only">
                                    {hint}
                                  </span>
                                ) : null}
                              </TableCell>
                            )
                          })}
                        </TableRow>
                      ))}
                    </Fragment>
                  ))}
                </TableBody>
              </Table>
            </div>
          )}
        </CardContent>
      </Card>

      <RoleDialog
        key={editing?.id ?? 'create'}
        open={dialogOpen}
        role={editing}
        onClose={() => {
          setDialogOpen(false)
          setEditing(null)
        }}
      />

      <ConfirmDialog
        open={deleting !== null}
        onOpenChange={(open) => {
          if (!open) {
            setDeleting(null)
            setDeleteError(null)
          }
        }}
        title={t('roles.page.deleteTitle')}
        description={t('roles.page.deleteDescription', { name: deleting?.label ?? '' })}
        isPending={deleteMutation.isPending}
        errorMessage={deleteError ?? undefined}
        onConfirm={() => {
          void confirmDelete()
        }}
      />
    </div>
  )
}
