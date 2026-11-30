import type { ReactNode } from 'react'
import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { can } from '@/lib/access'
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

/**
 * Route guard for pages that are only reachable with a concrete permission.
 * The API remains authoritative; this only keeps the SPA navigation honest.
 */
export function PermissionRoute({
  permission,
  children,
}: {
  permission: string
  children: ReactNode
}) {
  const { user, isLoading } = useUser()

  if (isLoading) {
    return <FullPageSpinner />
  }

  if (!user) {
    return <Navigate to="/login" replace />
  }

  if (!can(user.permissions, permission)) {
    return <Navigate to="/forbidden" replace />
  }

  return children
}
