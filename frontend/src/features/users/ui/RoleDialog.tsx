import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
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
import { FieldError } from '@/components/ui/field-error'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { roleLabel } from '@/features/auth/model/roles'
import { toApiError } from '@/lib/api-error'
import type { AdminUser } from '../api/usersApi'
import { roleChangeSchema, type RoleChangeValues } from '../model/schemas'
import { useChangeUserRole, useRoleOptions } from '../model/useUsers'

export interface RoleDialogProps {
  user: AdminUser | null
  onClose: () => void
}

export function RoleDialog({ user, onClose }: RoleDialogProps) {
  const mutation = useChangeUserRole()
  const roleOptions = useRoleOptions()
  const [formError, setFormError] = useState<string | null>(null)
  const [needsConfirmation, setNeedsConfirmation] = useState(false)
  const [confirmed, setConfirmed] = useState(false)

  const form = useForm<RoleChangeValues>({
    resolver: zodResolver(roleChangeSchema),
    defaultValues: { role: user?.roles[0] ?? '', reason: '' },
  })

  const onSubmit = form.handleSubmit(async (values) => {
    if (!user) {
      return
    }

    setFormError(null)

    if (needsConfirmation && ! confirmed) {
      setFormError('Подтвердите смену роли при незавершённых практиках.')

      return
    }

    try {
      await mutation.mutateAsync({
        id: user.id,
        ...values,
        confirm: needsConfirmation ? confirmed : undefined,
      })
      toast.success('Роль изменена. Сессии пользователя завершены.')
      onClose()
    } catch (error) {
      const apiError = toApiError(error)

      if (apiError.code === 'active_practices') {
        setNeedsConfirmation(true)
        setConfirmed(false)
        setFormError(apiError.message)

        return
      }

      if (apiError.code === 'role_unchanged') {
        setFormError(apiError.message)

        return
      }

      const reason = apiError.errors?.reason?.[0]
      if (reason) {
        form.setError('reason', { type: 'server', message: reason })

        return
      }

      setFormError(apiError.message)
    }
  })

  return (
    <Dialog open={user !== null} onOpenChange={(open) => (open ? undefined : onClose())}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Смена роли</DialogTitle>
          <DialogDescription>
            {user ? `${user.full_name} · сейчас: ${user.roles[0] ? roleLabel(user.roles[0], user.role_labels) : 'без роли'}` : ''}
          </DialogDescription>
        </DialogHeader>

        <form className="space-y-4" noValidate onSubmit={onSubmit}>
          {formError ? <Alert variant="destructive">{formError}</Alert> : null}

          {needsConfirmation ? (
            <label className="flex items-start gap-2 text-sm">
              <input
                type="checkbox"
                className="mt-0.5"
                checked={confirmed}
                onChange={(event) => {
                  setConfirmed(event.target.checked)
                  if (event.target.checked) {
                    setFormError(null)
                  }
                }}
              />
              <span>Подтверждаю смену роли при незавершённых практиках</span>
            </label>
          ) : null}

          <div className="space-y-2">
            <Label htmlFor="role-select">Новая роль</Label>
            <Select id="role-select" {...form.register('role')}>
              {roleOptions.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
            <FieldError message={form.formState.errors.role?.message} />
          </div>

          <div className="space-y-2">
            <Label htmlFor="role-reason">Причина</Label>
            <textarea
              id="role-reason"
              rows={3}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              placeholder="Например: переведён на должность преподавателя"
              {...form.register('reason')}
            />
            <p className="text-xs text-muted-foreground">
              Причина сохраняется в аудите и видна администраторам.
            </p>
            <FieldError message={form.formState.errors.reason?.message} />
          </div>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              Отмена
            </Button>
            <Button type="submit" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? <Spinner /> : null}
              Сменить роль
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
