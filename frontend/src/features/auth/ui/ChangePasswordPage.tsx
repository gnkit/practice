import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { FieldError } from '@/components/ui/field-error'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import { applyFieldErrors } from '@/lib/form-errors'
import { changePassword, logout, type AuthUser } from '../api/authApi'
import { changePasswordSchema, type ChangePasswordValues } from '../model/schemas'
import { authKeys, useUser } from '../model/useUser'
import { AuthCard } from './AuthCard'

const fields = ['current_password', 'password', 'password_confirmation'] as const

export function ChangePasswordPage() {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { user } = useUser()
  const [formError, setFormError] = useState<string | null>(null)

  const form = useForm<ChangePasswordValues>({
    resolver: zodResolver(changePasswordSchema),
    defaultValues: { current_password: '', password: '', password_confirmation: '' },
  })

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    try {
      await changePassword(values)
      queryClient.setQueryData<AuthUser | null>(authKeys.me, (previous) =>
        previous ? { ...previous, must_change_password: false } : previous,
      )
      toast.success('Пароль изменён.')
      navigate('/', { replace: true })
    } catch (error) {
      const apiError = toApiError(error)

      if (apiError.code === 'invalid_current_password') {
        form.setError('current_password', { type: 'server', message: apiError.message })

        return
      }

      applyFieldErrors(apiError, form.setError, fields)
      setFormError(apiError.message)
    }
  })

  const handleLogout = async () => {
    try {
      await logout()
    } finally {
      queryClient.setQueryData(authKeys.me, null)
      navigate('/login', { replace: true })
    }
  }

  return (
    <AuthCard
      title="Смена пароля"
      description={
        user
          ? `${user.full_name}, смените временный пароль, чтобы продолжить работу.`
          : 'Смените временный пароль, чтобы продолжить работу.'
      }
      footer={
        <button className="underline" type="button" onClick={() => void handleLogout()}>
          Выйти из аккаунта
        </button>
      }
    >
      <form className="space-y-4" noValidate onSubmit={onSubmit}>
        {formError ? <Alert variant="destructive">{formError}</Alert> : null}

        <div className="space-y-2">
          <Label htmlFor="current_password">Текущий пароль</Label>
          <Input
            id="current_password"
            type="password"
            autoComplete="current-password"
            aria-invalid={Boolean(form.formState.errors.current_password)}
            {...form.register('current_password')}
          />
          <FieldError message={form.formState.errors.current_password?.message} />
        </div>

        <div className="space-y-2">
          <Label htmlFor="password">Новый пароль</Label>
          <Input
            id="password"
            type="password"
            autoComplete="new-password"
            aria-invalid={Boolean(form.formState.errors.password)}
            {...form.register('password')}
          />
          <p className="text-xs text-muted-foreground">Минимум 10 символов.</p>
          <FieldError message={form.formState.errors.password?.message} />
        </div>

        <div className="space-y-2">
          <Label htmlFor="password_confirmation">Повторите пароль</Label>
          <Input
            id="password_confirmation"
            type="password"
            autoComplete="new-password"
            aria-invalid={Boolean(form.formState.errors.password_confirmation)}
            {...form.register('password_confirmation')}
          />
          <FieldError message={form.formState.errors.password_confirmation?.message} />
        </div>

        <Button className="w-full" type="submit" disabled={form.formState.isSubmitting}>
          {form.formState.isSubmitting ? <Spinner /> : null}
          Сохранить пароль
        </Button>
      </form>
    </AuthCard>
  )
}
