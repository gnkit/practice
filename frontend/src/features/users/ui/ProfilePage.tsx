import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { FieldError } from '@/components/ui/field-error'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { applyFieldErrors } from '@/lib/form-errors'
import { toApiError } from '@/lib/api-error'
import { changePassword } from '@/features/auth/api/authApi'
import { changePasswordSchema, type ChangePasswordValues } from '@/features/auth/model/schemas'
import { useUser } from '@/features/auth/model/useUser'
import { useRoleLabel } from '@/features/auth/model/useRoleLabel'
import { PageHeader } from '@/shared/ui/PageHeader'
import { ownProfileSchema, type OwnProfileValues } from '../model/schemas'
import { statusLabels, useUpdateOwnProfile } from '../model/useUsers'

export function ProfilePage() {
  const { user } = useUser()
  const roleLabel = useRoleLabel()
  const { t } = useTranslation()
  const mutation = useUpdateOwnProfile()
  const [error, setError] = useState<string | null>(null)
  const [passwordError, setPasswordError] = useState<string | null>(null)

  const form = useForm<OwnProfileValues>({
    resolver: zodResolver(ownProfileSchema),
    defaultValues: { email: user?.email ?? '' },
  })

  const passwordForm = useForm<ChangePasswordValues>({
    resolver: zodResolver(changePasswordSchema),
    defaultValues: { current_password: '', password: '', password_confirmation: '' },
  })

  const onSubmit = form.handleSubmit(async (values) => {
    setError(null)

    try {
      await mutation.mutateAsync({
        email: values.email ? values.email : null,
      })
      toast.success(t('users.profile.updatedToast'))
    } catch (submitError) {
      const apiError = toApiError(submitError)
      const emailError = apiError.errors?.email?.[0]

      if (emailError) {
        form.setError('email', { type: 'server', message: emailError })
      }

      setError(apiError.message)
    }
  })

  const onPasswordSubmit = passwordForm.handleSubmit(async (values) => {
    setPasswordError(null)

    try {
      await changePassword(values)
      passwordForm.reset()
      toast.success(t('auth.changePassword.success'))
    } catch (submitError) {
      const apiError = toApiError(submitError)

      if (apiError.code === 'invalid_current_password') {
        passwordForm.setError('current_password', { type: 'server', message: apiError.message })

        return
      }

      applyFieldErrors(apiError, passwordForm.setError, [
        'current_password',
        'password',
        'password_confirmation',
      ])
      setPasswordError(apiError.message)
    }
  })

  return (
    <div className="space-y-6">
      <PageHeader title={t('users.profile.title')} description={t('users.profile.description')} />

      <Card>
        <CardHeader>
          <CardTitle>{t('users.profile.credentials')}</CardTitle>
          <CardDescription>{t('users.profile.readOnly')}</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2">
          <div>
            <p className="text-xs uppercase tracking-wide text-muted-foreground">
              {t('users.profile.fullName')}
            </p>
            <p className="text-sm font-medium">{user?.full_name || '—'}</p>
          </div>
          <div>
            <p className="text-xs uppercase tracking-wide text-muted-foreground">
              {t('users.profile.iin')}
            </p>
            <p className="font-mono text-sm">{user?.iin ?? '—'}</p>
          </div>
          <div>
            <p className="text-xs uppercase tracking-wide text-muted-foreground">
              {t('users.profile.role')}
            </p>
            <p className="text-sm">
              {user?.roles.map((role) => roleLabel(role, user.role_labels)).join(', ') || '—'}
            </p>
            <p className="text-xs text-muted-foreground">
              {t('roles.active')}: {user?.active_role_label ?? '—'}
            </p>
          </div>
          <div>
            <p className="text-xs uppercase tracking-wide text-muted-foreground">
              {t('users.profile.status')}
            </p>
            <p className="text-sm">
              {user?.status ? (statusLabels(t)[user.status] ?? user.status) : '—'}
            </p>
          </div>
          <div>
            <p className="text-xs uppercase tracking-wide text-muted-foreground">
              {t('users.field.course')}
            </p>
            <p className="text-sm">{user?.course ?? '—'}</p>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{t('users.profile.contacts')}</CardTitle>
          <CardDescription>{t('users.profile.contactsDescription')}</CardDescription>
        </CardHeader>
        <CardContent>
          <form className="max-w-md space-y-4" noValidate onSubmit={onSubmit}>
            {error ? <Alert variant="destructive">{error}</Alert> : null}

            <div className="space-y-2">
              <Label htmlFor="profile-email">{t('common.email')}</Label>
              <Input id="profile-email" type="email" {...form.register('email')} />
              <FieldError message={form.formState.errors.email?.message} />
            </div>

            <Button type="submit" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? <Spinner /> : null}
              {t('common.save')}
            </Button>
          </form>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{t('auth.changePassword.title')}</CardTitle>
          <CardDescription>{t('users.profile.passwordDescription')}</CardDescription>
        </CardHeader>
        <CardContent>
          <form className="max-w-md space-y-4" noValidate onSubmit={onPasswordSubmit}>
            {passwordError ? <Alert variant="destructive">{passwordError}</Alert> : null}

            <div className="space-y-2">
              <Label htmlFor="profile-current-password">
                {t('auth.changePassword.currentPassword')}
              </Label>
              <Input
                id="profile-current-password"
                type="password"
                autoComplete="current-password"
                {...passwordForm.register('current_password')}
              />
              <FieldError message={passwordForm.formState.errors.current_password?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-new-password">{t('auth.changePassword.password')}</Label>
              <Input
                id="profile-new-password"
                type="password"
                autoComplete="new-password"
                {...passwordForm.register('password')}
              />
              <p className="text-xs text-muted-foreground">
                {t('auth.changePassword.passwordHint')}
              </p>
              <FieldError message={passwordForm.formState.errors.password?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-confirm-password">
                {t('auth.changePassword.confirmPassword')}
              </Label>
              <Input
                id="profile-confirm-password"
                type="password"
                autoComplete="new-password"
                {...passwordForm.register('password_confirmation')}
              />
              <FieldError message={passwordForm.formState.errors.password_confirmation?.message} />
            </div>

            <Button type="submit" disabled={passwordForm.formState.isSubmitting}>
              {passwordForm.formState.isSubmitting ? <Spinner /> : null}
              {t('auth.changePassword.submit')}
            </Button>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}
