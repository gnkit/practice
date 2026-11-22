import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { ErrorState } from '@/shared/ui/error-state'
import { FullPageSpinner } from '@/shared/ui/full-page-spinner'
import { useUser } from '../model/useUser'

interface AuthGateProps {
  redirectOnPasswordChange?: boolean
}

function AuthGate({ redirectOnPasswordChange = true }: AuthGateProps) {
  const location = useLocation()
  const { user, isLoading, isError, error, refetch } = useUser()

  if (isLoading) {
    return <FullPageSpinner />
  }

  if (isError) {
    return (
      <ErrorState
        message={error?.message}
        onRetry={() => {
          void refetch()
        }}
      />
    )
  }

  if (!user) {
    return (
      <Navigate
        to="/login"
        replace
        state={{ from: `${location.pathname}${location.search}` }}
      />
    )
  }

  if (redirectOnPasswordChange && user.must_change_password) {
    return <Navigate to="/password" replace />
  }

  return <Outlet />
}

/**
 * Full application access: an authenticated user with a permanent password.
 */
export function ProtectedRoute() {
  return <AuthGate />
}

/**
 * Session-only access, used by the forced password change screen.
 */
export function RequireAuth() {
  return <AuthGate redirectOnPasswordChange={false} />
}
