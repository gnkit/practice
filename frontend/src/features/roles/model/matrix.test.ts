import { describe, expect, it } from 'vitest'
import type { Role } from '../api/rolesApi'
import { permissionMatrixState } from './matrix'

const base: Role = {
  id: 1,
  name: 'dean',
  label: 'Декан',
  is_system: true,
  users_count: 0,
  permissions: [],
  grantable_permissions: ['diaries.view', 'orders.manage'],
}

describe('permissionMatrixState', () => {
  it('returns editable for a grantable permission', () => {
    expect(permissionMatrixState(base, 'orders.manage', [])).toBe('editable')
    expect(permissionMatrixState(base, 'orders.manage', ['orders.manage'])).toBe('editable')
  })

  it('returns locked for a not grantable permission that is not granted', () => {
    expect(permissionMatrixState(base, 'roles.manage', [])).toBe('locked')
  })

  it('returns legacy for a granted permission that is no longer grantable', () => {
    expect(permissionMatrixState(base, 'roles.manage', ['roles.manage'])).toBe('legacy')
  })

  it('follows the draft state, not the saved permissions', () => {
    const role = { ...base, permissions: ['roles.manage'] }

    expect(permissionMatrixState(role, 'roles.manage', [])).toBe('locked')
    expect(permissionMatrixState(role, 'roles.manage', ['roles.manage'])).toBe('legacy')
  })

  it('treats a removed legacy permission as locked afterwards', () => {
    const role = { ...base, permissions: ['roles.manage'] }

    expect(permissionMatrixState(role, 'roles.manage', ['roles.manage'])).toBe('legacy')
    expect(permissionMatrixState(role, 'roles.manage', [])).toBe('locked')
  })
})
