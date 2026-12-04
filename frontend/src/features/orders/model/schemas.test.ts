import { describe, expect, it } from 'vitest'
import { assignmentSchema } from './schemas'

const valid = {
  order_id: '1',
  student_id: '2',
  institution_id: '3',
  tutor_id: '4',
  starts_on: '2026-01-19',
  ends_on: '2026-02-01',
}

describe('assignmentSchema', () => {
  it('accepts a full assignment with a valid period', () => {
    expect(assignmentSchema.safeParse(valid).success).toBe(true)
  })

  it('requires both period bounds', () => {
    expect(assignmentSchema.safeParse({ ...valid, starts_on: '' }).success).toBe(false)
    expect(assignmentSchema.safeParse({ ...valid, ends_on: '' }).success).toBe(false)
  })

  it('rejects an end date before the start date', () => {
    const result = assignmentSchema.safeParse({ ...valid, ends_on: '2026-01-18' })

    expect(result.success).toBe(false)

    if (!result.success) {
      expect(result.error.issues[0]?.path).toEqual(['ends_on'])
    }
  })
})
