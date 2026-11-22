import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { FieldError } from '@/components/ui/field-error'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import { applyFieldErrors } from '@/lib/form-errors'
import { activate } from '../api/authApi'
import { activationSchema, type ActivationValues } from '../model/schemas'
import { authKeys } from '../model/useUser'
import { AuthCard } from './AuthCard'

const fields = ['iin', 'code', 'password', 'password_confirmation'] as const

export function ActivatePage() {
  const navigate = useNavigate()
  const location = useLocation()
  const queryClient = useQueryClient()
  const [formError, setFormError] = useState<string | null>(null)

  const prefillIin = (location.state as { iin?: string } | null)?.iin ?? ''

  const form = useForm<ActivationValues>({
    resolver: zodResolver(activationSchema),
    defaultValues: {
      iin: prefillIin,
      code: '',
      password: '',
      password_confirmation: '',
    },
  })

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    try {
      const user = await activate(values)
      queryClient.setQueryData(authKeys.me, user)
      toast.success('Аккаунт активирован. Добро пожаловать!')
      navigate('/', { replace: true })
    } catch (error) {
      const apiError = toApiError(error)

      if (apiError.code === 'user_not_found' || apiError.code === 'invalid_activation_code') {
        setFormError(apiError.message)

        return
      }

      applyFieldErrors(apiError, form.setError, fields)
      setFormError(apiError.message)
    }
  })

  return (
    <AuthCard
      title="Активация аккаунта"
      description="Введите ИИН, одноразовый код из сообщения и придумайте постоянный пароль."
      footer={
        <span>
          Уже активированы?{' '}
          <Link className="font-medium text-foreground underline" to="/login">
            Войти
          </Link>
        </span>
      }
    >
      <form className="space-y-4" noValidate onSubmit={onSubmit}>
        {formError ? <Alert variant="destructive">{formError}</Alert> : null}

        <div className="space-y-2">
          <Label htmlFor="iin">ИИН</Label>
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
          <Label htmlFor="code">Код активации</Label>
          <Input
            id="code"
            inputMode="numeric"
            autoComplete="one-time-code"
            aria-invalid={Boolean(form.formState.errors.code)}
            {...form.register('code')}
          />
          <FieldError message={form.formState.errors.code?.message} />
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
          Активировать
        </Button>
      </form>
    </AuthCard>
  )
}
