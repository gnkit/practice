import { describe, expect, it } from 'vitest'
import { buildProfilePayload, ownProfileSchema, userProfileSchema } from './schemas'

describe('buildProfilePayload', () => {
  it('converts empty strings to null', () => {
    expect(
      buildProfilePayload({
        last_name: '',
        first_name: 'Иван',
        email: '',
        phone: '',
        faculty_id: '',
        department_id: '',
        group_id: '',
      }),
    ).toMatchObject({
      last_name: null,
      first_name: 'Иван',
      email: null,
      phone: null,
      faculty_id: null,
      department_id: null,
      group_id: null,
    })
  })

  it('converts select values to numbers', () => {
    expect(
      buildProfilePayload({ faculty_id: '3', department_id: '7', group_id: '12' }),
    ).toMatchObject({ faculty_id: 3, department_id: 7, group_id: 12 })
  })

  it('ignores non numeric ids', () => {
    expect(buildProfilePayload({ group_id: 'abc' })).toMatchObject({ group_id: null })
  })
})

describe('userProfileSchema', () => {
  it('accepts an empty email', () => {
    expect(userProfileSchema.safeParse({ email: '' }).success).toBe(true)
  })

  it('rejects a broken email', () => {
    expect(userProfileSchema.safeParse({ email: 'not-an-email' }).success).toBe(false)
  })
})

describe('ownProfileSchema', () => {
  it('accepts a phone only', () => {
    expect(ownProfileSchema.safeParse({ email: '', phone: '+77011234567' }).success).toBe(true)
  })

  it('rejects a broken email', () => {
    expect(ownProfileSchema.safeParse({ email: 'x@' }).success).toBe(false)
  })
})
