import { describe, expect, it } from 'vitest'
import {
  departmentSchema,
  facultySchema,
  groupSchema,
  programGroupSchema,
  programSchema,
} from './schemas'

describe('facultySchema', () => {
  it('requires a Russian name', () => {
    expect(facultySchema.safeParse({ name_ru: '' }).success).toBe(false)
  })

  it('accepts optional translations', () => {
    expect(facultySchema.safeParse({ name_ru: 'Экономика', name_en: 'Economics' }).success).toBe(
      true,
    )
  })
})

describe('departmentSchema', () => {
  it('requires a faculty', () => {
    expect(departmentSchema.safeParse({ name_ru: 'Кафедра', faculty_id: '' }).success).toBe(false)
  })

  it('coerces the faculty id from a select value', () => {
    const result = departmentSchema.safeParse({ name_ru: 'Кафедра', faculty_id: '3' })

    expect(result.success).toBe(true)
    expect(result.data?.faculty_id).toBe(3)
  })
})

describe('programSchema', () => {
  it('accepts a known level', () => {
    expect(
      programSchema.safeParse({
        department_id: '1',
        code: '6B01501',
        name_ru: 'Информатика',
        level: 'bachelor',
      }).success,
    ).toBe(true)
  })

  it('rejects an unknown level', () => {
    expect(
      programSchema.safeParse({
        department_id: '1',
        code: '6B01501',
        name_ru: 'Информатика',
        level: 'doctorate',
      }).success,
    ).toBe(false)
  })

  it('requires a code', () => {
    expect(
      programSchema.safeParse({ department_id: '1', code: '', name_ru: 'Информатика' }).success,
    ).toBe(false)
  })

  it('accepts an empty or set programme group', () => {
    const base = {
      department_id: '1',
      code: '6B01501',
      name_ru: 'Информатика',
      level: 'bachelor',
    }

    expect(programSchema.safeParse({ ...base, program_group_id: '' }).success).toBe(true)
    expect(programSchema.safeParse({ ...base, program_group_id: '3' }).success).toBe(true)
  })
})

describe('programGroupSchema', () => {
  it('accepts a code and an optional department', () => {
    expect(
      programGroupSchema.safeParse({ code: 'B031', name_ru: 'Педагогика', department_id: '' })
        .success,
    ).toBe(true)
    expect(
      programGroupSchema.safeParse({ code: 'B031', name_ru: 'Педагогика', department_id: '2' })
        .success,
    ).toBe(true)
  })

  it('requires a code and a Russian name', () => {
    expect(programGroupSchema.safeParse({ code: '', name_ru: 'Педагогика' }).success).toBe(false)
    expect(programGroupSchema.safeParse({ code: 'B031', name_ru: '' }).success).toBe(false)
  })
})

describe('groupSchema', () => {
  const base = {
    program_id: '1',
    code: 'ПИ-21-1',
    name_ru: 'ПИ-21-1',
    language: 'ru',
  }

  it('accepts course 1..6', () => {
    for (const course of ['1', '6']) {
      expect(groupSchema.safeParse({ ...base, course }).success).toBe(true)
    }
  })

  it('rejects course 0 and 7', () => {
    for (const course of ['0', '7']) {
      expect(groupSchema.safeParse({ ...base, course }).success).toBe(false)
    }
  })

  it('rejects an unsupported language', () => {
    expect(groupSchema.safeParse({ ...base, course: '1', language: 'tr' }).success).toBe(false)
  })

  it('accepts kk and rejects the legacy kz language', () => {
    expect(groupSchema.safeParse({ ...base, course: '1', language: 'kk' }).success).toBe(true)
    expect(groupSchema.safeParse({ ...base, course: '1', language: 'kz' }).success).toBe(false)
  })
})
