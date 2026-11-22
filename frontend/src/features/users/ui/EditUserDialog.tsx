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
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import type { Department, Faculty, Group } from '@/features/reference-data/api/referenceApi'
import { useReferenceList } from '@/features/reference-data/model/useReference'
import type { AdminUser, UserProfilePayload } from '../api/usersApi'
import { buildProfilePayload, userProfileSchema, type UserProfileValues } from '../model/schemas'
import { useUpdateUser } from '../model/useUsers'

export interface EditUserDialogProps {
  user: AdminUser | null
  onClose: () => void
}

export function EditUserDialog({ user, onClose }: EditUserDialogProps) {
  const mutation = useUpdateUser()
  const [formError, setFormError] = useState<string | null>(null)

  const open = user !== null

  const { rows: faculties } = useReferenceList<Faculty>('faculties', { perPage: 100 }, { enabled: open })
  const { rows: departments } = useReferenceList<Department>(
    'departments',
    { perPage: 100 },
    { enabled: open },
  )
  const { rows: groups } = useReferenceList<Group>('groups', { perPage: 100 }, { enabled: open })

  const form = useForm<UserProfileValues>({
    resolver: zodResolver(userProfileSchema),
    defaultValues: {
      last_name: user?.last_name ?? '',
      first_name: user?.first_name ?? '',
      middle_name: user?.middle_name ?? '',
      email: user?.email ?? '',
      phone: user?.phone ?? '',
      position: user?.position ?? '',
      organization_name: user?.organization_name ?? '',
      faculty_id: user?.faculty ? String(user.faculty.id) : '',
      department_id: user?.department ? String(user.department.id) : '',
      group_id: user?.group ? String(user.group.id) : '',
    },
  })

  const onSubmit = form.handleSubmit(async (values) => {
    if (!user) {
      return
    }

    setFormError(null)

    try {
      await mutation.mutateAsync({ id: user.id, payload: buildProfilePayload(values) })
      toast.success('Профиль сохранён.')
      onClose()
    } catch (error) {
      const apiError = toApiError(error)
      const fields: Record<string, string | undefined> = {
        email: apiError.errors?.email?.[0],
        phone: apiError.errors?.phone?.[0],
        last_name: apiError.errors?.last_name?.[0],
        first_name: apiError.errors?.first_name?.[0],
      }

      for (const [field, message] of Object.entries(fields)) {
        if (message) {
          form.setError(field as keyof UserProfileValues, { type: 'server', message })
        }
      }

      setFormError(apiError.message)
    }
  })

  return (
    <Dialog open={open} onOpenChange={(next) => (next ? undefined : onClose())}>
      <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>Профиль пользователя</DialogTitle>
          <DialogDescription>
            {user ? `${user.full_name || 'Без имени'} · ${user.iin ?? 'без ИИН'}` : ''}
          </DialogDescription>
        </DialogHeader>

        <form className="space-y-4" noValidate onSubmit={onSubmit}>
          {formError ? <Alert variant="destructive">{formError}</Alert> : null}

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label htmlFor="profile-last-name">Фамилия</Label>
              <Input id="profile-last-name" {...form.register('last_name')} />
              <FieldError message={form.formState.errors.last_name?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-first-name">Имя</Label>
              <Input id="profile-first-name" {...form.register('first_name')} />
              <FieldError message={form.formState.errors.first_name?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-middle-name">Отчество</Label>
              <Input id="profile-middle-name" {...form.register('middle_name')} />
              <FieldError message={form.formState.errors.middle_name?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-phone">Телефон</Label>
              <Input id="profile-phone" placeholder="+77011234567" {...form.register('phone')} />
              <FieldError message={form.formState.errors.phone?.message} />
            </div>

            <div className="space-y-2 sm:col-span-2">
              <Label htmlFor="profile-email">Email</Label>
              <Input id="profile-email" type="email" {...form.register('email')} />
              <FieldError message={form.formState.errors.email?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-faculty">Факультет</Label>
              <Select id="profile-faculty" {...form.register('faculty_id')}>
                <option value="">Не выбран</option>
                {faculties.map((faculty) => (
                  <option key={faculty.id} value={faculty.id}>
                    {faculty.name}
                  </option>
                ))}
              </Select>
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-department">Кафедра</Label>
              <Select id="profile-department" {...form.register('department_id')}>
                <option value="">Не выбрана</option>
                {departments.map((department) => (
                  <option key={department.id} value={department.id}>
                    {department.name}
                  </option>
                ))}
              </Select>
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-group">Группа</Label>
              <Select id="profile-group" {...form.register('group_id')}>
                <option value="">Не выбрана</option>
                {groups.map((group) => (
                  <option key={group.id} value={group.id}>
                    {group.code}
                  </option>
                ))}
              </Select>
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-position">Должность</Label>
              <Input id="profile-position" {...form.register('position')} />
            </div>

            <div className="space-y-2 sm:col-span-2">
              <Label htmlFor="profile-organization">Организация</Label>
              <Input id="profile-organization" {...form.register('organization_name')} />
            </div>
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

export type { UserProfilePayload }
