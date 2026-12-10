import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router-dom'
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

/**
 * The one-time token comes in the URL fragment, which browsers never send to
 * the server, so it cannot reach nginx or proxy access logs.
 */
function readTokenFromHash(): string {
  return decodeURIComponent(window.location.hash.replace(/^#/, ''))
}

export function SetPasswordPage() {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { t } = useTranslation()
  const [token] = useState(readTokenFromHash)
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [pending, setPending] = useState(false)

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    setError(null)

    if (password.length < 10) {
      setError(t('auth.setPassword.tooShort'))
      return
    }

    if (password !== confirmation) {
      setError(t('auth.setPassword.mismatch'))
      return
    }

    setPending(true)

    try {
      const user = await setPasswordByToken({
        token,
        password,
        password_confirmation: confirmation,
      })

      if (user === null) {
        queryClient.clear()
        toast.success(t('auth.setPassword.passwordChanged'))
        window.history.replaceState(null, '', '/login')
        navigate('/login', { replace: true })

        return
      }

      queryClient.clear()
      queryClient.setQueryData(authKeys.me, user)
      toast.success(t('auth.setPassword.success'))
      window.history.replaceState(null, '', '/')
      navigate('/', { replace: true })
    } catch (failure) {
      setError(toApiError(failure).message)
    } finally {
      setPending(false)
    }
  }

  if (token === '') {
    return (
      <AuthCard
        title={t('auth.setPassword.title')}
        description={t('auth.setPassword.invalidDescription')}
      >
        <Alert variant="destructive">{t('auth.setPassword.noToken')}</Alert>
      </AuthCard>
    )
  }

  return (
    <AuthCard title={t('auth.setPassword.title')} description={t('auth.setPassword.description')}>
      <form className="space-y-4" noValidate onSubmit={submit}>
        {error ? <Alert variant="destructive">{error}</Alert> : null}

        <div className="space-y-2">
          <Label htmlFor="set-password">{t('auth.setPassword.password')}</Label>
          <Input
            id="set-password"
            type="password"
            autoComplete="new-password"
            value={password}
            onChange={(event) => setPassword(event.target.value)}
          />
        </div>

        <div className="space-y-2">
          <Label htmlFor="set-password-confirmation">{t('auth.setPassword.confirmPassword')}</Label>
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
          {t('auth.setPassword.submit')}
        </Button>
      </form>
    </AuthCard>
  )
}
