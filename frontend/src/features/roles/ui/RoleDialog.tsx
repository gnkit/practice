import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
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
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import type { Role } from '../api/rolesApi'
import { createRoleSchema, type CreateRoleValues } from '../model/schemas'
import { useCreateRole, useUpdateRole } from '../model/useRoles'

export interface RoleDialogProps {
  open: boolean
  role: Role | null
  onClose: () => void
}

export function RoleDialog({ open, role, onClose }: RoleDialogProps) {
  const createMutation = useCreateRole()
  const updateMutation = useUpdateRole()
  const { t } = useTranslation()
  const [formError, setFormError] = useState<string | null>(null)

  const form = useForm<CreateRoleValues>({
    resolver: zodResolver(createRoleSchema),
    defaultValues: { name: role?.name ?? '' },
  })

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    try {
      if (role) {
        await updateMutation.mutateAsync({ id: role.id, name: values.name })
        toast.success(t('roles.dialog.renamedToast'))
      } else {
        await createMutation.mutateAsync({ name: values.name })
        toast.success(t('roles.dialog.createdToast'))
      }

      form.reset({ name: '' })
      onClose()
    } catch (error) {
      const apiError = toApiError(error)
      const nameError = apiError.errors?.name?.[0]

      if (nameError) {
        form.setError('name', { type: 'server', message: nameError })
      }

      setFormError(apiError.message)
    }
  })

  return (
    <Dialog open={open} onOpenChange={(next) => (next ? undefined : onClose())}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>
            {role ? t('roles.dialog.renameTitle') : t('roles.dialog.createTitle')}
          </DialogTitle>
          <DialogDescription>
            {role ? t('roles.dialog.renameDescription') : t('roles.dialog.createDescription')}
          </DialogDescription>
        </DialogHeader>

        <form className="space-y-4" noValidate onSubmit={onSubmit}>
          {formError ? <Alert variant="destructive">{formError}</Alert> : null}

          <div className="space-y-2">
            <Label htmlFor="role-name">{t('roles.dialog.name')}</Label>
            <Input
              id="role-name"
              placeholder={t('roles.dialog.namePlaceholder')}
              {...form.register('name')}
            />
            <FieldError message={form.formState.errors.name?.message} />
          </div>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              {t('common.cancel')}
            </Button>
            <Button type="submit" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? <Spinner /> : null}
              {t('common.save')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
