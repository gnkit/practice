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
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import { applyFieldErrors } from '@/lib/form-errors'
import type {
  Department,
  Faculty,
  Group,
  Institution,
  Program,
  ProgramGroup,
} from '@/features/reference-data/api/referenceApi'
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
  const { t } = useTranslation()
  const [formError, setFormError] = useState<string | null>(null)

  const open = user !== null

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
  const { rows: groups } = useReferenceList<Group>('groups', { perPage: 100 }, { enabled: open })
  const { rows: programs } = useReferenceList<Program>(
    'programs',
    { perPage: 100 },
    { enabled: open },
  )
  const { rows: programGroups } = useReferenceList<ProgramGroup>(
    'program-groups',
    { perPage: 100 },
    { enabled: open },
  )
  const { rows: institutions, error: institutionsError } = useReferenceList<Institution>(
    'institutions',
    { perPage: 100 },
    { enabled: open },
  )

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
              <Label htmlFor="profile-faculty">{t('users.field.faculty')}</Label>
              <Select id="profile-faculty" {...form.register('faculty_id')}>
                <option value="">{t('users.field.notSelected')}</option>
                {faculties.map((faculty) => (
                  <option key={faculty.id} value={faculty.id}>
                    {faculty.name}
                  </option>
                ))}
              </Select>
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-department">{t('users.field.department')}</Label>
              <Select id="profile-department" {...form.register('department_id')}>
                <option value="">{t('users.field.notSelectedF')}</option>
                {departments.map((department) => (
                  <option key={department.id} value={department.id}>
                    {department.name}
                  </option>
                ))}
              </Select>
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-program">{t('users.field.program')}</Label>
              <Select id="profile-program" {...form.register('program_id')}>
                <option value="">{t('users.field.notSelectedF')}</option>
                {programs.map((program) => (
                  <option key={program.id} value={program.id}>
                    {program.code} · {program.name}
                  </option>
                ))}
              </Select>
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-program-group">{t('users.field.programGroup')}</Label>
              <Select id="profile-program-group" {...form.register('program_group_id')}>
                <option value="">{t('users.field.notSelectedF')}</option>
                {programGroups.map((programGroup) => (
                  <option key={programGroup.id} value={programGroup.id}>
                    {programGroup.code} · {programGroup.name}
                  </option>
                ))}
              </Select>
              <FieldError message={form.formState.errors.program_group_id?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-group">{t('users.field.group')}</Label>
              <Select id="profile-group" {...form.register('group_id')}>
                <option value="">{t('users.field.notSelectedF')}</option>
                {groups.map((group) => (
                  <option key={group.id} value={group.id}>
                    {group.code}
                  </option>
                ))}
              </Select>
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
              <Label htmlFor="profile-institution">{t('users.field.institution')}</Label>
              <Select id="profile-institution" {...form.register('institution_id')}>
                <option value="">{t('users.field.notSelectedF')}</option>
                {institutions.map((institution) => (
                  <option key={institution.id} value={institution.id}>
                    {institution.name}
                  </option>
                ))}
              </Select>
              <FieldError message={institutionsError?.message} />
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
