import { useQueryClient } from '@tanstack/react-query'
import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { setAuthErrorHandler } from '@/shared/api/axiosApi'
import { authErrorTarget } from '../model/authErrorTarget'
import { authKeys } from '../model/useUser'

/**
 * Bridges the axios client with the router: expired sessions return to the
 * login screen, a forbidden request opens /forbidden, a forced password change
 * jumps to the password screen.
 */
export function AuthErrorBridge() {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { t } = useTranslation()

  useEffect(() => {
    setAuthErrorHandler((error) => {
      switch (authErrorTarget(error)) {
        case 'login':
          queryClient.clear()
          queryClient.setQueryData(authKeys.me, null)
          navigate('/login', { replace: true })
          break

        case 'password':
          navigate('/password', { replace: true })
          break

        case 'forbidden':
          navigate('/forbidden', { replace: true })
          break

        case 'activate':
          toast.info(t('auth.errors.notActivated'))
          queryClient.clear()
          queryClient.setQueryData(authKeys.me, null)
          navigate('/login', { replace: true })
          break

        case 'blocked':
          toast.error(t('auth.errors.blocked'))
          queryClient.clear()
          queryClient.setQueryData(authKeys.me, null)
          navigate('/login', { replace: true })
          break

        default:
          break
      }
    })

    return () => setAuthErrorHandler(null)
  }, [navigate, queryClient, t])

  return null
}
