import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import type { Department, Faculty } from '@/features/reference-data/api/referenceApi'
import { useReferenceList } from '@/features/reference-data/model/useReference'
import type { AdminUser, UserScopeInput } from '../api/usersApi'
import { useUpdateUserScopes } from '../model/useUsers'

export interface ScopesDialogProps {
  user: AdminUser | null
  onClose: () => void
}

export function ScopesDialog({ user, onClose }: ScopesDialogProps) {
  const open = user !== null
  const mutation = useUpdateUserScopes()
  const { t } = useTranslation()
  const [error, setError] = useState<string | null>(null)
  const [selected, setSelected] = useState<string[]>(() =>
    (user?.scopes ?? []).map((scope) => `${scope.scope_type}:${scope.scope_id}`),
  )

  const { rows: faculties } = useReferenceList<Faculty>(
    'faculties',
    { perPage: 100 },
    { enabled: open },
  )
  const { rows: departments } = useReferenceList<Department>(
    'departments',
    { perPage: 100 },
    { enabled: open },
  )

  const toggle = (key: string) => {
    setSelected((current) =>
      current.includes(key) ? current.filter((item) => item !== key) : [...current, key],
    )
  }

  const save = async () => {
    if (!user) {
      return
    }

    setError(null)

    const scopes: UserScopeInput[] = selected.map((key) => {
      const [scopeType, scopeId] = key.split(':')

      return {
        scope_type: scopeType === 'department' ? 'department' : 'faculty',
        scope_id: Number(scopeId),
      }
    })

    try {
      await mutation.mutateAsync({ id: user.id, scopes })
      toast.success(t('users.scopes.savedToast'))
      onClose()
    } catch (saveError) {
      setError(toApiError(saveError).message)
    }
  }

  return (
    <Dialog open={open} onOpenChange={(next) => (next ? undefined : onClose())}>
      <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{t('users.scopes.title')}</DialogTitle>
          <DialogDescription>
            {user ? `${user.full_name} · ${user.roles[0] ?? t('users.scopes.noRole')}` : ''}
          </DialogDescription>
        </DialogHeader>

        {error ? <Alert variant="destructive">{error}</Alert> : null}

        <Alert variant="warning">
          {t('users.scopes.warning')}
        </Alert>

        <div className="grid gap-6 sm:grid-cols-2">
          <div>
            <p className="pb-2 text-sm font-medium">{t('users.scopes.faculties')}</p>
            <div className="max-h-56 space-y-1 overflow-y-auto rounded-md border p-2">
              {faculties.length === 0 ? (
                <p className="p-2 text-sm text-muted-foreground">{t('users.scopes.emptyReference')}</p>
              ) : null}
              {faculties.map((faculty) => {
                const key = `faculty:${faculty.id}`

                return (
                  <label key={key} className="flex items-center gap-2 text-sm">
                    <input
                      type="checkbox"
                      checked={selected.includes(key)}
                      onChange={() => toggle(key)}
                    />
                    <span className="truncate">{faculty.name}</span>
                  </label>
                )
              })}
            </div>
          </div>

          <div>
            <p className="pb-2 text-sm font-medium">{t('users.scopes.departments')}</p>
            <div className="max-h-56 space-y-1 overflow-y-auto rounded-md border p-2">
              {departments.length === 0 ? (
                <p className="p-2 text-sm text-muted-foreground">{t('users.scopes.emptyReference')}</p>
              ) : null}
              {departments.map((department) => {
                const key = `department:${department.id}`

                return (
                  <label key={key} className="flex items-center gap-2 text-sm">
                    <input
                      type="checkbox"
                      checked={selected.includes(key)}
                      onChange={() => toggle(key)}
                    />
                    <span className="truncate">{department.name}</span>
                  </label>
                )
              })}
            </div>
          </div>
        </div>

        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button disabled={mutation.isPending} onClick={() => void save()}>
            {mutation.isPending ? <Spinner /> : null}
            {t('common.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
