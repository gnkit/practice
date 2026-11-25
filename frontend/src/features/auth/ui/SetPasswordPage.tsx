import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import { setPasswordByToken } from '../api/authApi'
import { authKeys } from '../model/useUser'
import { AuthCard } from './AuthCard'

export function SetPasswordPage() {
  const { token = '' } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [pending, setPending] = useState(false)

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    setError(null)

    if (password.length < 10) {
      setError('Пароль: минимум 10 символов.')
      return
    }

    if (password !== confirmation) {
      setError('Пароли не совпадают.')
      return
    }

    setPending(true)

    try {
      const user = await setPasswordByToken({
        token,
        password,
        password_confirmation: confirmation,
      })
      queryClient.setQueryData(authKeys.me, user)
      toast.success('Пароль установлен.')
      navigate('/', { replace: true })
    } catch (failure) {
      setError(toApiError(failure).message)
    } finally {
      setPending(false)
    }
  }

  if (token === '') {
    return (
      <AuthCard title="Установка пароля" description="Ссылка недействительна.">
        <Alert variant="destructive">В ссылке нет токена.</Alert>
      </AuthCard>
    )
  }

  return (
    <AuthCard
      title="Установка пароля"
      description="Задайте пароль для входа в систему практики."
    >
      <form className="space-y-4" noValidate onSubmit={submit}>
        {error ? <Alert variant="destructive">{error}</Alert> : null}

        <div className="space-y-2">
          <Label htmlFor="set-password">Пароль</Label>
          <Input
            id="set-password"
            type="password"
            autoComplete="new-password"
            value={password}
            onChange={(event) => setPassword(event.target.value)}
          />
        </div>

        <div className="space-y-2">
          <Label htmlFor="set-password-confirmation">Повторите пароль</Label>
          <Input
            id="set-password-confirmation"
            type="password"
            autoComplete="new-password"
            value={confirmation}
            onChange={(event) => setConfirmation(event.target.value)}
          />
        </div>

        <Button className="w-full" type="submit" disabled={pending}>
          {pending ? <Spinner /> : null}
          Установить пароль
        </Button>
      </form>
    </AuthCard>
  )
}
