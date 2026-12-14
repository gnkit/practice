import { describe, expect, it } from 'vitest'
import { currentAcademicYear } from './academicYear'

const years = [
  { year: '2024-2025', starts_on: '2024-09-01', ends_on: '2025-08-31' },
  { year: '2025-2026', starts_on: '2025-09-01', ends_on: '2026-08-31' },
  { year: '2026-2027', starts_on: '2026-09-01', ends_on: '2027-08-31' },
]

describe('currentAcademicYear', () => {
  it('picks the year that contains today', () => {
    expect(currentAcademicYear(years, '2026-03-01')).toBe('2025-2026')
  })

  it('falls back to the newest year outside every range', () => {
    expect(currentAcademicYear(years, '2030-01-01')).toBe('2026-2027')
  })

  it('ignores years without both dates', () => {
    expect(
      currentAcademicYear(
        [{ year: '2027-2028', starts_on: null, ends_on: null }, ...years],
        '2026-03-01',
      ),
    ).toBe('2025-2026')
  })

  it('returns null for an empty list', () => {
    expect(currentAcademicYear([], '2026-03-01')).toBeNull()
  })
})
