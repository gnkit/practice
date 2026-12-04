import { describe, expect, it } from 'vitest'
import { samePermissions, togglePermission, type Role } from './rolesApi'

describe('samePermissions', () => {
  it('ignores order', () => {
    expect(samePermissions(['a', 'b'], ['b', 'a'])).toBe(true)
  })

  it('detects additions and removals', () => {
    expect(samePermissions(['a'], ['a', 'b'])).toBe(false)
    expect(samePermissions(['a', 'b'], ['a'])).toBe(false)
  })
})

describe('togglePermission', () => {
  it('adds a missing permission', () => {
    expect(togglePermission(['a'], 'b')).toEqual(['a', 'b'])
  })

  it('removes an existing permission', () => {
    expect(togglePermission(['a', 'b'], 'a')).toEqual(['b'])
  })

  it('does not mutate the input', () => {
    const input = ['a']
    togglePermission(input, 'b')

    expect(input).toEqual(['a'])
  })
})

describe('Role shape', () => {
  it('carries the server-driven grantable set for the matrix (092)', () => {
    const role: Role = {
      id: 1,
      name: 'dean',
      label: 'Декан',
      is_system: true,
      users_count: 2,
      permissions: ['diaries.view'],
      grantable_permissions: ['diaries.view', 'orders.manage'],
    }

    expect(role.grantable_permissions).toEqual(['diaries.view', 'orders.manage'])
  })
})
