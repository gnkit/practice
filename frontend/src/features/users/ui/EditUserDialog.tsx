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
import type { AdminUser, UserProfilePayload } from '../api/usersApi'
import { buildProfilePayload, userProfileSchema, type UserProfileValues } from '../model/schemas'
import { useUpdateUser } from '../model/useUsers'

export interface EditUserDialogProps {
  user: AdminUser | null
  onClose: () => void
}

export function EditUserDialog({ user, onClose }: EditUserDialogProps) {
  const mutation = useUpdateUser()
  const { t } = useTranslation()
  const [formError, setFormError] = useState<string | null>(null)

  const open = user !== null

  const form = useForm<UserProfileValues>({
    resolver: zodResolver(userProfileSchema),
    defaultValues: {
      last_name: user?.last_name ?? '',
      first_name: user?.first_name ?? '',
      middle_name: user?.middle_name ?? '',
      email: user?.email ?? '',
      faculty_id: user?.faculty ? String(user.faculty.id) : '',
      department_id: user?.department ? String(user.department.id) : '',
      program_id: user?.program ? String(user.program.id) : '',
      program_group_id: user?.program_group ? String(user.program_group.id) : '',
      group_id: user?.group ? String(user.group.id) : '',
      institution_id: user?.institution ? String(user.institution.id) : '',
      course: user?.course ? String(user.course) : '',
    },
  })

  const facultyId = useWatch({ control: form.control, name: 'faculty_id' }) ?? ''
  const departmentId = useWatch({ control: form.control, name: 'department_id' }) ?? ''
  const programId = useWatch({ control: form.control, name: 'program_id' }) ?? ''
  const programGroupId = useWatch({ control: form.control, name: 'program_group_id' }) ?? ''
  const groupId = useWatch({ control: form.control, name: 'group_id' }) ?? ''
  const institutionId = useWatch({ control: form.control, name: 'institution_id' }) ?? ''

  const onSubmit = form.handleSubmit(async (values) => {
    if (!user) {
      return
    }

    setFormError(null)

    try {
      await mutation.mutateAsync({ id: user.id, payload: buildProfilePayload(values) })
      toast.success(t('users.edit.savedToast'))
      onClose()
    } catch (error) {
      const apiError = toApiError(error)

      applyFieldErrors(apiError, form.setError, [
        'last_name',
        'first_name',
        'middle_name',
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
          <DialogTitle>{t('users.edit.title')}</DialogTitle>
          <DialogDescription>
            {user
              ? t('users.edit.subtitle', {
                  name: user.full_name || t('users.edit.noName'),
                  iin: user.iin ?? t('users.edit.noIin'),
                })
              : ''}
          </DialogDescription>
        </DialogHeader>

        {user && (user.must_change_password || user.password_changed_at === null) ? (
          <Alert>{t('users.edit.initialPasswordNotice')}</Alert>
        ) : null}

        <form className="space-y-4" noValidate onSubmit={onSubmit}>
          {formError ? <Alert variant="destructive">{formError}</Alert> : null}

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label htmlFor="profile-last-name">{t('users.field.lastName')}</Label>
              <Input id="profile-last-name" {...form.register('last_name')} />
              <FieldError message={form.formState.errors.last_name?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-first-name">{t('users.field.firstName')}</Label>
              <Input id="profile-first-name" {...form.register('first_name')} />
              <FieldError message={form.formState.errors.first_name?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-middle-name">{t('users.field.middleName')}</Label>
              <Input id="profile-middle-name" {...form.register('middle_name')} />
              <FieldError message={form.formState.errors.middle_name?.message} />
            </div>

            <div className="space-y-2 sm:col-span-2">
              <Label htmlFor="profile-email">{t('common.email')}</Label>
              <Input id="profile-email" type="email" {...form.register('email')} />
              <FieldError message={form.formState.errors.email?.message} />
            </div>

            <div className="space-y-2">
              <ReferenceSelect
                id="profile-faculty"
                label={t('users.field.faculty')}
                resource="faculties"
                value={facultyId}
                onChange={(value) => form.setValue('faculty_id', value, { shouldValidate: true })}
                placeholder={t('users.field.notSelected')}
                enabled={open}
                initialLabel={user?.faculty?.name}
              />
            </div>

            <div className="space-y-2">
              <ReferenceSelect
                id="profile-department"
                label={t('users.field.department')}
                resource="departments"
                value={departmentId}
                onChange={(value) =>
                  form.setValue('department_id', value, { shouldValidate: true })
                }
                placeholder={t('users.field.notSelectedF')}
                filter={{ faculty_id: facultyId || undefined }}
                enabled={open}
                initialLabel={user?.department?.name}
              />
            </div>

            <div className="space-y-2">
              <ReferenceSelect
                id="profile-program"
                label={t('users.field.program')}
                resource="programs"
                value={programId}
                onChange={(value) => form.setValue('program_id', value, { shouldValidate: true })}
                placeholder={t('users.field.notSelectedF')}
                filter={{ department_id: departmentId || undefined }}
                enabled={open}
                withCode
                initialLabel={
                  user?.program ? `${user.program.code} · ${user.program.name}` : undefined
                }
              />
            </div>

            <div className="space-y-2">
              <ReferenceSelect
                id="profile-program-group"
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
                initialLabel={
                  user?.program_group
                    ? `${user.program_group.code} · ${user.program_group.name}`
                    : undefined
                }
              />
              <FieldError message={form.formState.errors.program_group_id?.message} />
            </div>

            <div className="space-y-2">
              <ReferenceSelect
                id="profile-group"
                label={t('users.field.group')}
                resource="groups"
                value={groupId}
                onChange={(value) => form.setValue('group_id', value, { shouldValidate: true })}
                placeholder={t('users.field.notSelectedF')}
                filter={{ program_id: programId || undefined }}
                enabled={open}
                withCode
                initialLabel={user?.group?.code}
              />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-course">{t('users.field.course')}</Label>
              <Select id="profile-course" {...form.register('course')}>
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
                id="profile-institution"
                label={t('users.field.institution')}
                resource="institutions"
                value={institutionId}
                onChange={(value) =>
                  form.setValue('institution_id', value, { shouldValidate: true })
                }
                placeholder={t('users.field.notSelectedF')}
                enabled={open}
                initialLabel={user?.institution?.name}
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
              {t('common.save')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

export type { UserProfilePayload }
