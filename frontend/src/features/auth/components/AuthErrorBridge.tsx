import { useQueryClient } from '@tanstack/react-query'
import { useEffect } from 'react'
import { useNavigate } from 'react-router-dom'
import { setAuthErrorHandler } from '@/shared/api/axiosApi'
import { authKeys } from '../model/useUser'

/**
 * Bridges the axios client with the router: an expired session drops the
 * cached user and returns to the login screen, a forced password change
 * jumps to the password screen.
 */
export function AuthErrorBridge() {
  const navigate = useNavigate()
  const queryClient = useQueryClient()

  useEffect(() => {
    setAuthErrorHandler((error) => {
      if (error.status === 401) {
        queryClient.setQueryData(authKeys.me, null)
        navigate('/login', { replace: true })

        return
      }

      if (error.code === 'password_change_required') {
        navigate('/password', { replace: true })
      }
    })

    return () => setAuthErrorHandler(null)
  }, [navigate, queryClient])

  return null
}
