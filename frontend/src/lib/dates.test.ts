import { describe, expect, it } from 'vitest'
import { addDaysIso, formatIsoDate, formatIsoDateTime } from './dates'

describe('formatIsoDate', () => {
  it('formats a date-only value', () => {
    expect(formatIsoDate('2026-12-03')).toBe('03.12.2026')
  })

  it('returns malformed input unchanged', () => {
    expect(formatIsoDate('2026-12')).toBe('2026-12')
  })
})

describe('addDaysIso', () => {
  it('adds days across a month boundary', () => {
    expect(addDaysIso('2026-01-31', 1)).toBe('2026-02-01')
  })

  it('subtracts days across a year boundary', () => {
    expect(addDaysIso('2026-01-01', -1)).toBe('2025-12-31')
  })

  it('returns malformed input unchanged', () => {
    expect(addDaysIso('2026-01', 1)).toBe('2026-01')
  })
})

describe('formatIsoDateTime', () => {
  it('formats a timestamp in local time', () => {
    const local = new Date(2026, 11, 3, 1, 30)

    expect(formatIsoDateTime(local.toISOString())).toBe('03.12.2026')
  })

  it('returns malformed input unchanged', () => {
    expect(formatIsoDateTime('not-a-date')).toBe('not-a-date')
  })
})
