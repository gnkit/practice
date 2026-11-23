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
  const editing = role !== null
  const createMutation = useCreateRole()
  const updateMutation = useUpdateRole()
  const [formError, setFormError] = useState<string | null>(null)

  const form = useForm<CreateRoleValues>({
    resolver: zodResolver(createRoleSchema),
    defaultValues: { name: role?.name ?? '', label: role?.label ?? '' },
  })

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    try {
      if (role) {
        await updateMutation.mutateAsync({ id: role.id, label: values.label })
        toast.success('Роль обновлена.')
      } else {
        await createMutation.mutateAsync({ name: values.name, label: values.label })
        toast.success('Роль создана. Настройте её права в матрице.')
      }

      form.reset({ name: '', label: '' })
      onClose()
    } catch (error) {
      const apiError = toApiError(error)
      const nameError = apiError.errors?.name?.[0]
      const labelError = apiError.errors?.label?.[0]

      if (nameError) {
        form.setError('name', { type: 'server', message: nameError })
      }

      if (labelError) {
        form.setError('label', { type: 'server', message: labelError })
      }

      setFormError(apiError.message)
    }
  })

  return (
    <Dialog open={open} onOpenChange={(next) => (next ? undefined : onClose())}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{editing ? 'Изменить роль' : 'Новая роль'}</DialogTitle>
          <DialogDescription>
            {editing
              ? 'Имя роли неизменяемо: на него ссылаются права и пользователи.'
              : 'После создания выдайте роли права в матрице.'}
          </DialogDescription>
        </DialogHeader>

        <form className="space-y-4" noValidate onSubmit={onSubmit}>
          {formError ? <Alert variant="destructive">{formError}</Alert> : null}

          {editing ? null : (
            <div className="space-y-2">
              <Label htmlFor="role-name">Имя (латиницей)</Label>
              <Input id="role-name" placeholder="auditor" {...form.register('name')} />
              <p className="text-xs text-muted-foreground">
                Используется в коде и API, менять нельзя.
              </p>
              <FieldError message={form.formState.errors.name?.message} />
            </div>
          )}

          <div className="space-y-2">
            <Label htmlFor="role-label">Название</Label>
            <Input id="role-label" {...form.register('label')} />
            <FieldError message={form.formState.errors.label?.message} />
          </div>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              Отмена
            </Button>
            <Button type="submit" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? <Spinner /> : null}
              Сохранить
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
