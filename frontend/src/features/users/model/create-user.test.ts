import { describe, expect, it } from 'vitest'
import { buildCreateUserPayload, createUserSchema } from './schemas'

const base = {
  iin: '990101300123',
  last_name: 'Иванов',
  first_name: 'Иван',
  roles: ['student'],
}

describe('createUserSchema', () => {
  it('accepts a minimal student', () => {
    expect(createUserSchema.safeParse(base).success).toBe(true)
  })

  it('accepts a staff role combination', () => {
    expect(createUserSchema.safeParse({ ...base, roles: ['teacher', 'department_head'] }).success).toBe(
      true,
    )
  })

  it('requires a twelve digit IIN', () => {
    expect(createUserSchema.safeParse({ ...base, iin: '12345' }).success).toBe(false)
  })

  it('requires last and first name', () => {
    expect(createUserSchema.safeParse({ ...base, last_name: '' }).success).toBe(false)
    expect(createUserSchema.safeParse({ ...base, first_name: '' }).success).toBe(false)
  })

  it('requires at least one role', () => {
    expect(createUserSchema.safeParse({ ...base, roles: [] }).success).toBe(false)
  })

  it('rejects a broken email', () => {
    expect(createUserSchema.safeParse({ ...base, email: 'x@' }).success).toBe(false)
  })
})

describe('buildCreateUserPayload', () => {
  it('sends the roles and normalises empty values', () => {
    expect(
      buildCreateUserPayload({
        ...base,
        middle_name: '',
        email: '',
        faculty_id: '',
        department_id: '',
        program_id: '4',
        program_group_id: '3',
        group_id: '7',
        institution_id: '9',
        course: '2',
      }),
    ).toMatchObject({
      iin: '990101300123',
      roles: ['student'],
      program_id: 4,
      program_group_id: 3,
      group_id: 7,
      institution_id: 9,
      course: 2,
      email: null,
    })
  })
})
