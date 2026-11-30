import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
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
import { FieldError } from '@/components/ui/field-error'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { useRoleLabel } from '@/features/auth/model/useRoleLabel'
import { toApiError } from '@/lib/api-error'
import type { AdminUser } from '../api/usersApi'
import { roleChangeSchema, type RoleChangeValues } from '../model/schemas'
import { useChangeUserRoles, useRoleOptions } from '../model/useUsers'
import { RolePicker } from './RolePicker'

export interface RoleDialogProps {
  user: AdminUser | null
  onClose: () => void
}

export function RoleDialog({ user, onClose }: RoleDialogProps) {
  const roleLabel = useRoleLabel()
  const { t } = useTranslation()
  const mutation = useChangeUserRoles()
  const roleOptions = useRoleOptions()
  const [formError, setFormError] = useState<string | null>(null)
  const [needsConfirmation, setNeedsConfirmation] = useState(false)
  const [confirmed, setConfirmed] = useState(false)

  const form = useForm<RoleChangeValues>({
    resolver: zodResolver(roleChangeSchema),
    defaultValues: { roles: user?.roles ?? [], reason: '' },
  })

  const roles = useWatch({ control: form.control, name: 'roles' })

  const onSubmit = form.handleSubmit(async (values) => {
    if (!user) {
      return
    }

    setFormError(null)

    if (needsConfirmation && !confirmed) {
      setFormError(t('users.role.confirmRequired'))

      return
    }

    try {
      await mutation.mutateAsync({
        id: user.id,
        roles: values.roles,
        reason: values.reason,
        confirm: needsConfirmation ? confirmed : undefined,
      })
      toast.success(t('users.role.changedToast'))
      onClose()
    } catch (error) {
      const apiError = toApiError(error)

      if (apiError.code === 'active_practices') {
        setNeedsConfirmation(true)
        setConfirmed(false)
        setFormError(apiError.message)

        return
      }

      if (
        apiError.code === 'role_family_mixed' ||
        apiError.code === 'role_family_single_required' ||
        apiError.code === 'role_last_required'
      ) {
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
          <DialogTitle>{t('users.role.title')}</DialogTitle>
          <DialogDescription>
            {user
              ? t('users.role.subtitle', {
                  name: user.full_name,
                  role:
                    user.roles
                      .map((role) => roleLabel(role, user.role_labels))
                      .join(', ') || t('users.role.noRole'),
                })
              : ''}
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
              <span>{t('users.role.confirmCheckbox')}</span>
            </label>
          ) : null}

          <div className="space-y-2">
            <Label>{t('users.field.roles')}</Label>
            <RolePicker
              options={roleOptions}
              value={roles}
              onChange={(next) => {
                // A confirmation prompt belongs to the role set that triggered
                // it; changing the selection asks again only when needed.
                setNeedsConfirmation(false)
                setConfirmed(false)
                form.setValue('roles', next, { shouldValidate: true, shouldDirty: true })
              }}
            />
            <FieldError message={form.formState.errors.roles?.message} />
          </div>

          <div className="space-y-2">
            <Label htmlFor="role-reason">{t('users.role.reason')}</Label>
            <textarea
              id="role-reason"
              rows={3}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              placeholder={t('users.role.reasonPlaceholder')}
              {...form.register('reason')}
            />
            <p className="text-xs text-muted-foreground">
              {t('users.role.reasonHint')}
            </p>
            <FieldError message={form.formState.errors.reason?.message} />
          </div>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              {t('common.cancel')}
            </Button>
            <Button type="submit" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? <Spinner /> : null}
              {t('users.role.submit')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
