import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { FieldError } from '@/components/ui/field-error'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { applyFieldErrors } from '@/lib/form-errors'
import { toApiError } from '@/lib/api-error'
import { login, type AuthUser } from '../api/authApi'
import { loginSchema, type LoginValues } from '../model/schemas'
import { authKeys } from '../model/useUser'
import { AuthCard } from './AuthCard'

const fields = ['iin', 'password'] as const

export function LoginPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const queryClient = useQueryClient()
  const { t } = useTranslation()
  const [formError, setFormError] = useState<string | null>(null)

  const form = useForm<LoginValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { iin: '', password: '' },
  })

  const handleError = (error: unknown) => {
    const apiError = toApiError(error)

    switch (apiError.code) {
      case 'activation_required':
        toast.info(t('auth.login.notActivated'))
        navigate('/activate', {
          replace: true,
          state: { iin: form.getValues('iin') },
        })

        return
      case 'password_change_required': {
        const user = (apiError.body as { user?: AuthUser } | undefined)?.user

        if (user) {
          queryClient.clear()
          queryClient.setQueryData(authKeys.me, user)
        }

        navigate('/password', { replace: true })

        return
      }
      case 'invalid_credentials':
      case 'account_blocked':
        setFormError(apiError.message)

        return
      default:
        break
    }

    applyFieldErrors(apiError, form.setError, fields)
    setFormError(apiError.message)
  }

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    try {
      const user = await login(values)
      // The login screen can be reached from a previous account's session;
      // drop every cached query before exposing the new user's data.
      queryClient.clear()
      queryClient.setQueryData(authKeys.me, user)

      const from = (location.state as { from?: string } | null)?.from
      navigate(from && from !== '/login' ? from : '/', { replace: true })
    } catch (error) {
      handleError(error)
    }
  })

  return (
    <AuthCard
      title={t('auth.login.title')}
      description={t('auth.login.description')}
      footer={
        <span className="space-y-2">
          <span className="block">
            {t('auth.login.footerQuestion')}{' '}
            <Link className="font-medium text-foreground underline" to="/activate">
              {t('auth.login.activateLink')}
            </Link>
          </span>
          <span className="block">
            <Link className="font-medium text-foreground underline" to="/password/reset">
              {t('auth.login.resetLink')}
            </Link>
          </span>
        </span>
      }
    >
      <form className="space-y-4" noValidate onSubmit={onSubmit}>
        {formError ? <Alert variant="destructive">{formError}</Alert> : null}

        <div className="space-y-2">
          <Label htmlFor="iin">{t('auth.login.iin')}</Label>
          <Input
            id="iin"
            inputMode="numeric"
            autoComplete="username"
            maxLength={12}
            placeholder="123456789012"
            aria-invalid={Boolean(form.formState.errors.iin)}
            {...form.register('iin')}
          />
          <FieldError message={form.formState.errors.iin?.message} />
        </div>

        <div className="space-y-2">
          <Label htmlFor="password">{t('auth.login.password')}</Label>
          <Input
            id="password"
            type="password"
            autoComplete="current-password"
            aria-invalid={Boolean(form.formState.errors.password)}
            {...form.register('password')}
          />
          <FieldError message={form.formState.errors.password?.message} />
        </div>

        <Button className="w-full" type="submit" disabled={form.formState.isSubmitting}>
          {form.formState.isSubmitting ? <Spinner /> : null}
          {t('auth.login.submit')}
        </Button>
      </form>
    </AuthCard>
  )
}
