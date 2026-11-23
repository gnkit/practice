import { describe, expect, it } from 'vitest'
import { canManageUsers, canReadUsers, roleChangeSchema } from './schemas'

describe('roleChangeSchema', () => {
  it('accepts a role with a meaningful reason', () => {
    expect(
      roleChangeSchema.safeParse({
        role: 'teacher',
        reason: 'Переведён на должность преподавателя',
      }).success,
    ).toBe(true)
  })

  it('requires a role', () => {
    expect(roleChangeSchema.safeParse({ role: '', reason: 'Причина есть' }).success).toBe(false)
  })

  it('requires a reason of at least five characters', () => {
    expect(roleChangeSchema.safeParse({ role: 'teacher', reason: 'ок' }).success).toBe(false)
  })

  it('rejects a too long reason', () => {
    expect(roleChangeSchema.safeParse({ role: 'teacher', reason: 'а'.repeat(501) }).success).toBe(
      false,
    )
  })
})

describe('access helpers', () => {
  it('reads users with users.view', () => {
    expect(canReadUsers(['users.view'])).toBe(true)
    expect(canReadUsers(['reference.view'])).toBe(false)
  })

  it('manages users only with users.manage', () => {
    expect(canManageUsers(['users.manage'])).toBe(true)
    expect(canManageUsers(['users.view'])).toBe(false)
    expect(canManageUsers([])).toBe(false)
  })
})
