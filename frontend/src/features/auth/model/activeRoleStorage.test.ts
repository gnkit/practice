import { beforeEach, describe, expect, it } from 'vitest'
import {
  ACTIVE_ROLE_STORAGE_PREFIX,
  activeRoleStorageKey,
  clearAllStoredActiveRoles,
  clearStoredActiveRole,
  readStoredActiveRole,
  storeActiveRole,
} from './activeRoleStorage'

describe('active role storage', () => {
  beforeEach(() => {
    window.localStorage.clear()
  })

  it('scopes the key by user id', () => {
    expect(activeRoleStorageKey(7)).toBe(`${ACTIVE_ROLE_STORAGE_PREFIX}.7`)
    expect(activeRoleStorageKey('abc')).toBe(`${ACTIVE_ROLE_STORAGE_PREFIX}.abc`)

    storeActiveRole(7, 'teacher')
    storeActiveRole(8, 'student')

    expect(readStoredActiveRole(7)).toBe('teacher')
    expect(readStoredActiveRole(8)).toBe('student')
    expect(window.localStorage.getItem(ACTIVE_ROLE_STORAGE_PREFIX)).toBeNull()
  })

  it('does not fall back to another user or the legacy global key', () => {
    window.localStorage.setItem(ACTIVE_ROLE_STORAGE_PREFIX, 'teacher')
    window.localStorage.setItem(`${ACTIVE_ROLE_STORAGE_PREFIX}.8`, 'student')

    expect(readStoredActiveRole(7)).toBeNull()
  })

  it('clears only the requested user key', () => {
    storeActiveRole(7, 'teacher')
    storeActiveRole(8, 'student')

    clearStoredActiveRole(7)

    expect(readStoredActiveRole(7)).toBeNull()
    expect(readStoredActiveRole(8)).toBe('student')
  })

  it('removes every user key and the legacy key on logout', () => {
    window.localStorage.setItem(ACTIVE_ROLE_STORAGE_PREFIX, 'legacy')
    storeActiveRole(7, 'teacher')
    storeActiveRole(8, 'student')
    window.localStorage.setItem('practice.locale', 'kk')

    clearAllStoredActiveRoles()

    expect(window.localStorage.getItem(ACTIVE_ROLE_STORAGE_PREFIX)).toBeNull()
    expect(readStoredActiveRole(7)).toBeNull()
    expect(readStoredActiveRole(8)).toBeNull()
    expect(window.localStorage.getItem('practice.locale')).toBe('kk')
  })
})
