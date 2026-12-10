import { describe, expect, it } from 'vitest'
import { ApiError } from '@/lib/api-error'
import { authErrorTarget } from './authErrorTarget'

function error(status: number, code?: string): ApiError {
  return new ApiError('message', status, code)
}

describe('authErrorTarget', () => {
  it('sends 401 to login', () => {
    expect(authErrorTarget(error(401))).toBe('login')
  })

  it('sends a forced password change to the password screen', () => {
    expect(authErrorTarget(error(403, 'password_change_required'))).toBe('password')
  })

  it('sends a legacy pending account back to login', () => {
    expect(authErrorTarget(error(403, 'activation_required'))).toBe('login')
  })

  it('sends blocked accounts to login', () => {
    expect(authErrorTarget(error(403, 'account_blocked'))).toBe('blocked')
  })

  it('sends a plain 403 to the forbidden page', () => {
    expect(authErrorTarget(error(403))).toBe('forbidden')
  })

  it('ignores validation and server errors', () => {
    expect(authErrorTarget(error(422))).toBeNull()
    expect(authErrorTarget(error(500))).toBeNull()
    expect(authErrorTarget(error(0))).toBeNull()
  })
})
