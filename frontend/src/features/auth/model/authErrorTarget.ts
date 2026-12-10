import type { ApiError } from '@/lib/api-error'

export type AuthErrorTarget = 'login' | 'password' | 'forbidden' | 'blocked' | null

/**
 * Maps an API error to the screen the app should show.
 * Auth endpoints are never routed through this helper: the login and
 * set-password pages handle their own codes.
 */
export function authErrorTarget(error: ApiError): AuthErrorTarget {
  if (error.status === 401) {
    return 'login'
  }

  switch (error.code) {
    case 'password_change_required':
      return 'password'
    case 'activation_required':
      return 'login'
    case 'account_blocked':
      return 'blocked'
    default:
      break
  }

  if (error.status === 403) {
    return 'forbidden'
  }

  return null
}
