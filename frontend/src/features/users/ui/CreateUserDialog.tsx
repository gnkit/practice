import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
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
import type { AdminUser } from '../api/usersApi'
import { buildCreateUserPayload, createUserSchema, type CreateUserValues } from '../model/schemas'
import { useCreateUser, useRoleOptions } from '../model/useUsers'

export interface CreateUserDialogProps {
  open: boolean
  onClose: () => void
  onCreated: (user: AdminUser) => void
}

const emptyValues: CreateUserValues = {
  iin: '',
  last_name: '',
  first_name: '',
  middle_name: '',
  role: 'student',
  email: '',
  phone: '',
  position: '',
  organization_name: '',
  faculty_id: '',
  department_id: '',
  group_id: '',
}

export function CreateUserDialog({ open, onClose, onCreated }: CreateUserDialogProps) {
  const mutation = useCreateUser()
  const roleOptions = useRoleOptions()
  const [formError, setFormError] = useState<string | null>(null)

  const { rows: faculties } = useReferenceList<Faculty>('faculties', { perPage: 100 }, { enabled: open })
  const { rows: departments } = useReferenceList<Department>(
    'departments',
    { perPage: 100 },
    { enabled: open },
  )
  const { rows: groups } = useReferenceList<Group>('groups', { perPage: 100 }, { enabled: open })

  const form = useForm<CreateUserValues>({
    resolver: zodResolver(createUserSchema),
    defaultValues: emptyValues,
  })

  const role = useWatch({ control: form.control, name: 'role' })
  const isExternal = role === 'subject_teacher' || role === 'class_teacher'
  const isStudent = role === 'student'

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    try {
      const user = await mutation.mutateAsync(buildCreateUserPayload(values))
      toast.success('Пользователь создан. Выдайте код активации.')
      form.reset(emptyValues)
      onCreated(user)
    } catch (error) {
      const apiError = toApiError(error)
      const fields: Record<string, string | undefined> = {
        iin: apiError.errors?.iin?.[0],
        email: apiError.errors?.email?.[0],
        last_name: apiError.errors?.last_name?.[0],
        first_name: apiError.errors?.first_name?.[0],
        role: apiError.errors?.role?.[0],
        organization_name: apiError.errors?.organization_name?.[0],
      }

      for (const [field, message] of Object.entries(fields)) {
        if (message) {
          form.setError(field as keyof CreateUserValues, { type: 'server', message })
        }
      }

      setFormError(apiError.message)
    }
  })

  return (
    <Dialog open={open} onOpenChange={(next) => (next ? undefined : onClose())}>
      <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>Новый пользователь</DialogTitle>
          <DialogDescription>
            Аккаунт создаётся без пароля. Пароль задаётся при активации по одноразовому коду.
          </DialogDescription>
        </DialogHeader>

        <form className="space-y-4" noValidate onSubmit={onSubmit}>
          {formError ? <Alert variant="destructive">{formError}</Alert> : null}

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label htmlFor="create-iin">ИИН</Label>
              <Input
                id="create-iin"
                inputMode="numeric"
                maxLength={12}
                placeholder="123456789012"
                {...form.register('iin')}
              />
              <FieldError message={form.formState.errors.iin?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="create-role">Роль</Label>
              <Select id="create-role" {...form.register('role')}>
                {roleOptions.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </Select>
              <FieldError message={form.formState.errors.role?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="create-last-name">Фамилия</Label>
              <Input id="create-last-name" {...form.register('last_name')} />
              <FieldError message={form.formState.errors.last_name?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="create-first-name">Имя</Label>
              <Input id="create-first-name" {...form.register('first_name')} />
              <FieldError message={form.formState.errors.first_name?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="create-middle-name">Отчество</Label>
              <Input id="create-middle-name" {...form.register('middle_name')} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="create-phone">Телефон</Label>
              <Input id="create-phone" placeholder="+77011234567" {...form.register('phone')} />
              <FieldError message={form.formState.errors.phone?.message} />
            </div>

            <div className="space-y-2 sm:col-span-2">
              <Label htmlFor="create-email">Email</Label>
              <Input id="create-email" type="email" {...form.register('email')} />
              <FieldError message={form.formState.errors.email?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="create-faculty">Факультет</Label>
              <Select id="create-faculty" {...form.register('faculty_id')}>
                <option value="">Не выбран</option>
                {faculties.map((faculty) => (
                  <option key={faculty.id} value={faculty.id}>
                    {faculty.name}
                  </option>
                ))}
              </Select>
            </div>

            <div className="space-y-2">
              <Label htmlFor="create-department">Кафедра</Label>
              <Select id="create-department" {...form.register('department_id')}>
                <option value="">Не выбрана</option>
                {departments.map((department) => (
                  <option key={department.id} value={department.id}>
                    {department.name}
                  </option>
                ))}
              </Select>
            </div>

            {isStudent ? (
              <div className="space-y-2">
                <Label htmlFor="create-group">Группа</Label>
                <Select id="create-group" {...form.register('group_id')}>
                  <option value="">Не выбрана</option>
                  {groups.map((group) => (
                    <option key={group.id} value={group.id}>
                      {group.code}
                    </option>
                  ))}
                </Select>
                <p className="text-xs text-muted-foreground">
                  Можно оставить пустой и назначить группу позже.
                </p>
              </div>
            ) : null}

            <div className="space-y-2">
              <Label htmlFor="create-position">Должность</Label>
              <Input id="create-position" {...form.register('position')} />
            </div>

            {isExternal ? (
              <div className="space-y-2 sm:col-span-2">
                <Label htmlFor="create-organization">Организация</Label>
                <Input
                  id="create-organization"
                  placeholder="ТОО «Ромашка»"
                  {...form.register('organization_name')}
                />
                <FieldError message={form.formState.errors.organization_name?.message} />
              </div>
            ) : null}
          </div>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              Отмена
            </Button>
            <Button type="submit" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? <Spinner /> : null}
              Создать
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
