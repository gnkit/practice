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
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import { applyFieldErrors } from '@/lib/form-errors'
import { ReferenceSelect } from '@/features/reference-data/ui/ReferenceSelect'
import type { AdminUser } from '../api/usersApi'
import { buildCreateUserPayload, createUserSchema, type CreateUserValues } from '../model/schemas'
import { useCreateUser, useRoleOptions } from '../model/useUsers'
import { RolePicker } from './RolePicker'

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
  roles: ['student'],
  email: '',
  faculty_id: '',
  department_id: '',
  program_id: '',
  program_group_id: '',
  group_id: '',
  institution_id: '',
  course: '',
}

export function CreateUserDialog({ open, onClose, onCreated }: CreateUserDialogProps) {
  const mutation = useCreateUser()
  const roleOptions = useRoleOptions()
  const { t } = useTranslation()
  const [formError, setFormError] = useState<string | null>(null)

  const form = useForm<CreateUserValues>({
    resolver: zodResolver(createUserSchema),
    defaultValues: emptyValues,
  })

  const roles = useWatch({ control: form.control, name: 'roles' })
  const facultyId = useWatch({ control: form.control, name: 'faculty_id' }) ?? ''
  const departmentId = useWatch({ control: form.control, name: 'department_id' }) ?? ''
  const programId = useWatch({ control: form.control, name: 'program_id' }) ?? ''
  const programGroupId = useWatch({ control: form.control, name: 'program_group_id' }) ?? ''
  const groupId = useWatch({ control: form.control, name: 'group_id' }) ?? ''
  const institutionId = useWatch({ control: form.control, name: 'institution_id' }) ?? ''
  const isStudent = roles.includes('student')

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    try {
      const user = await mutation.mutateAsync(buildCreateUserPayload(values))
      toast.success(t('users.create.toast'))
      form.reset(emptyValues)
      onCreated(user)
    } catch (error) {
      const apiError = toApiError(error)

      applyFieldErrors(apiError, form.setError, [
        'iin',
        'last_name',
        'first_name',
        'middle_name',
        'roles',
        'email',
        'faculty_id',
        'department_id',
        'program_id',
        'program_group_id',
        'group_id',
        'institution_id',
        'course',
      ] as const)

      setFormError(apiError.message)
    }
  })

  return (
    <Dialog open={open} onOpenChange={(next) => (next ? undefined : onClose())}>
      <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{t('users.create.title')}</DialogTitle>
          <DialogDescription>{t('users.create.description')}</DialogDescription>
        </DialogHeader>

        <form className="space-y-4" noValidate onSubmit={onSubmit}>
          {formError ? <Alert variant="destructive">{formError}</Alert> : null}

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label htmlFor="create-iin">{t('users.field.iin')}</Label>
              <Input
                id="create-iin"
                inputMode="numeric"
                maxLength={12}
                placeholder="123456789012"
                {...form.register('iin')}
              />
              <FieldError message={form.formState.errors.iin?.message} />
            </div>

            <div className="space-y-2 sm:col-span-2">
              <Label>{t('users.field.roles')}</Label>
              <RolePicker
                options={roleOptions}
                value={roles}
                onChange={(next) => {
                  form.setValue('roles', next, { shouldValidate: true, shouldDirty: true })
                }}
              />
              <FieldError message={form.formState.errors.roles?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="create-last-name">{t('users.field.lastName')}</Label>
              <Input id="create-last-name" {...form.register('last_name')} />
              <FieldError message={form.formState.errors.last_name?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="create-first-name">{t('users.field.firstName')}</Label>
              <Input id="create-first-name" {...form.register('first_name')} />
              <FieldError message={form.formState.errors.first_name?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="create-middle-name">{t('users.field.middleName')}</Label>
              <Input id="create-middle-name" {...form.register('middle_name')} />
            </div>

            <div className="space-y-2 sm:col-span-2">
              <Label htmlFor="create-email">{t('common.email')}</Label>
              <Input id="create-email" type="email" {...form.register('email')} />
              <FieldError message={form.formState.errors.email?.message} />
            </div>

            <ReferenceSelect
              id="create-faculty"
              label={t('users.field.faculty')}
              resource="faculties"
              value={facultyId}
              onChange={(value) => form.setValue('faculty_id', value, { shouldValidate: true })}
              placeholder={t('users.field.notSelected')}
              enabled={open}
            />

            <ReferenceSelect
              id="create-department"
              label={t('users.field.department')}
              resource="departments"
              value={departmentId}
              onChange={(value) => form.setValue('department_id', value, { shouldValidate: true })}
              placeholder={t('users.field.notSelectedF')}
              filter={{ faculty_id: facultyId || undefined }}
              enabled={open}
            />

            <ReferenceSelect
              id="create-program"
              label={t('users.field.program')}
              resource="programs"
              value={programId}
              onChange={(value) => form.setValue('program_id', value, { shouldValidate: true })}
              placeholder={t('users.field.notSelectedF')}
              filter={{ department_id: departmentId || undefined }}
              enabled={open}
              withCode
            />

            <div className="space-y-2">
              <ReferenceSelect
                id="create-program-group"
                label={t('users.field.programGroup')}
                resource="program-groups"
                value={programGroupId}
                onChange={(value) =>
                  form.setValue('program_group_id', value, { shouldValidate: true })
                }
                placeholder={t('users.field.notSelectedF')}
                filter={{ department_id: departmentId || undefined }}
                enabled={open}
                withCode
              />
              <FieldError message={form.formState.errors.program_group_id?.message} />
            </div>

            {isStudent ? (
              <div className="space-y-2">
                <ReferenceSelect
                  id="create-group"
                  label={t('users.field.group')}
                  resource="groups"
                  value={groupId}
                  onChange={(value) => form.setValue('group_id', value, { shouldValidate: true })}
                  placeholder={t('users.field.notSelectedF')}
                  filter={{ program_id: programId || undefined }}
                  enabled={open}
                  withCode
                />
                <p className="text-xs text-muted-foreground">{t('users.create.groupHint')}</p>
              </div>
            ) : null}

            <div className="space-y-2">
              <Label htmlFor="create-course">{t('users.field.course')}</Label>
              <Select id="create-course" {...form.register('course')}>
                <option value="">{t('users.field.notSelectedF')}</option>
                {[1, 2, 3, 4, 5, 6].map((course) => (
                  <option key={course} value={course}>
                    {course}
                  </option>
                ))}
              </Select>
              <FieldError message={form.formState.errors.course?.message} />
            </div>

            <div className="space-y-2">
              <ReferenceSelect
                id="create-institution"
                label={t('users.field.institution')}
                resource="institutions"
                value={institutionId}
                onChange={(value) =>
                  form.setValue('institution_id', value, { shouldValidate: true })
                }
                placeholder={t('users.field.notSelectedF')}
                enabled={open}
              />
              <FieldError message={form.formState.errors.institution_id?.message} />
            </div>
          </div>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              {t('common.cancel')}
            </Button>
            <Button type="submit" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? <Spinner /> : null}
              {t('common.create')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
