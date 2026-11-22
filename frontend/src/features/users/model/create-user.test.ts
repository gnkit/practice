import { describe, expect, it } from 'vitest'
import { buildCreateUserPayload, createUserSchema } from './schemas'

const base = {
  iin: '990101300123',
  last_name: 'Иванов',
  first_name: 'Иван',
  role: 'student',
}

describe('createUserSchema', () => {
  it('accepts a minimal student', () => {
    expect(createUserSchema.safeParse(base).success).toBe(true)
  })

  it('requires a twelve digit IIN', () => {
    expect(createUserSchema.safeParse({ ...base, iin: '12345' }).success).toBe(false)
  })

  it('requires last and first name', () => {
    expect(createUserSchema.safeParse({ ...base, last_name: '' }).success).toBe(false)
    expect(createUserSchema.safeParse({ ...base, first_name: '' }).success).toBe(false)
  })

  it('requires a role', () => {
    expect(createUserSchema.safeParse({ ...base, role: '' }).success).toBe(false)
  })

  it('rejects a broken email', () => {
    expect(createUserSchema.safeParse({ ...base, email: 'x@' }).success).toBe(false)
  })

  it('requires an organization for external teachers', () => {
    const external = { ...base, role: 'subject_teacher', organization_name: '' }

    expect(createUserSchema.safeParse(external).success).toBe(false)
    expect(
      createUserSchema.safeParse({ ...external, organization_name: 'ТОО «Ромашка»' }).success,
    ).toBe(true)
  })

  it('does not require an organization for university teachers', () => {
    expect(createUserSchema.safeParse({ ...base, role: 'teacher' }).success).toBe(true)
  })
})

describe('buildCreateUserPayload', () => {
  it('sends the role and normalises empty values', () => {
    expect(
      buildCreateUserPayload({
        ...base,
        middle_name: '',
        email: '',
        phone: '',
        faculty_id: '',
        department_id: '',
        group_id: '7',
        position: '',
        organization_name: '',
      }),
    ).toMatchObject({
      iin: '990101300123',
      role: 'student',
      group_id: 7,
      email: null,
      phone: null,
      organization_name: null,
    })
  })
})
