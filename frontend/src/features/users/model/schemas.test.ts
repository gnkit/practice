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
  it('lets admin, umo, dean and head read users', () => {
    for (const role of ['admin', 'umo', 'dean', 'department_head']) {
      expect(canReadUsers([role])).toBe(true)
    }
  })

  it('denies other roles', () => {
    for (const role of ['student', 'teacher', 'ccibp', 'subject_teacher']) {
      expect(canReadUsers([role])).toBe(false)
    }
  })

  it('lets only admin manage users', () => {
    expect(canManageUsers(['admin'])).toBe(true)
    expect(canManageUsers(['umo'])).toBe(false)
    expect(canManageUsers(['dean'])).toBe(false)
  })
})
