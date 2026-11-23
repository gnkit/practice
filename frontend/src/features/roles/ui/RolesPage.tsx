import { Fragment, useState } from 'react'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Spinner } from '@/components/ui/spinner'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { toApiError } from '@/lib/api-error'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { PageHeader } from '@/shared/ui/PageHeader'
import { samePermissions, togglePermission, type Role } from '../api/rolesApi'
import { useDeleteRole, usePermissionCatalog, useRoles, useSaveMatrix } from '../model/useRoles'
import { RoleDialog } from './RoleDialog'

export function RolesPage() {
  const { user } = useUser()
  const canManage = can(user?.permissions ?? [], 'roles.manage')

  const { roles, isLoading, error, refetch } = useRoles()
  const { groups } = usePermissionCatalog()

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

  const toggle = (role: Role, permission: string) => {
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
      toast.success('Матрица прав сохранена.')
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
      toast.success('Роль удалена.')
      setDeleting(null)
    } catch (deleteFailure) {
      setDeleteError(toApiError(deleteFailure).message)
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Роли и права"
        description="Роли — наборы прав. Изменения применяются сразу после сохранения."
        actions={
          canManage ? (
            <Button
              onClick={() => {
                setEditing(null)
                setDialogOpen(true)
              }}
            >
              Добавить роль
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
              Повторить
            </Button>
          </div>
        </Alert>
      ) : null}

      {saveError ? <Alert variant="destructive">{saveError}</Alert> : null}

      {changedRoles.length > 0 ? (
        <Alert>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <span>Несохранённых изменений: {changedRoles.length}</span>
            <div className="flex gap-2">
              <Button variant="outline" size="sm" onClick={() => setChanges({})}>
                Сбросить
              </Button>
              <Button size="sm" disabled={saveMutation.isPending} onClick={() => void save()}>
                {saveMutation.isPending ? <Spinner /> : null}
                Сохранить
              </Button>
            </div>
          </div>
        </Alert>
      ) : null}

      <Card>
        <CardHeader>
          <CardTitle>Матрица прав</CardTitle>
          <CardDescription>
            Системные роли нельзя удалить, но их права можно менять. Снять
            <span className="whitespace-nowrap"> «Управление ролями» </span>
            с себя нельзя.
          </CardDescription>
        </CardHeader>
        <CardContent>
          {isLoading ? (
            <div className="flex items-center gap-2 py-8 text-sm text-muted-foreground">
              <Spinner />
              Загрузка…
            </div>
          ) : (
            <div className="overflow-x-auto">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead className="sticky left-0 bg-background">Право</TableHead>
                    {roles.map((role) => (
                      <TableHead key={role.name} className="min-w-36 text-center align-top">
                        <div className="font-medium">{role.label}</div>
                        <div className="text-xs font-normal text-muted-foreground">
                          {role.name} · {role.users_count} чел.
                        </div>
                        {role.is_system ? (
                          <div className="text-xs font-normal text-muted-foreground">системная</div>
                        ) : null}
                        {canManage ? (
                          <div className="mt-1 flex justify-center gap-1">
                            <Button
                              variant="ghost"
                              size="sm"
                              onClick={() => {
                                setEditing(role)
                                setDialogOpen(true)
                              }}
                            >
                              Изменить
                            </Button>
                            {role.is_system ? null : (
                              <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                  setDeleteError(null)
                                  setDeleting(role)
                                }}
                              >
                                Удалить
                              </Button>
                            )}
                          </div>
                        ) : null}
                      </TableHead>
                    ))}
                  </TableRow>
                </TableHeader>

                <TableBody>
                  {groups.map((group) => (
                    <Fragment key={group.key}>
                      <TableRow className="bg-muted/60 hover:bg-muted/60">
                        <TableCell
                          className="sticky left-0 bg-muted/60 font-medium"
                          colSpan={roles.length + 1}
                        >
                          {group.label}
                        </TableCell>
                      </TableRow>

                      {group.permissions.map((permission) => (
                        <TableRow key={permission.name}>
                          <TableCell className="sticky left-0 bg-background">
                            <div className="text-sm">{permission.label}</div>
                            <div className="font-mono text-xs text-muted-foreground">
                              {permission.name}
                            </div>
                          </TableCell>

                          {roles.map((role) => (
                            <TableCell key={`${role.name}-${permission.name}`} className="text-center">
                              <input
                                type="checkbox"
                                aria-label={`${role.label}: ${permission.label}`}
                                checked={permissionsFor(role).includes(permission.name)}
                                disabled={!canManage}
                                onChange={() => toggle(role, permission.name)}
                              />
                            </TableCell>
                          ))}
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
        title="Удалить роль?"
        description={`Роль «${deleting?.label ?? ''}» будет удалена. Удалить можно только роль без пользователей.`}
        isPending={deleteMutation.isPending}
        errorMessage={deleteError ?? undefined}
        onConfirm={() => {
          void confirmDelete()
        }}
      />
    </div>
  )
}
