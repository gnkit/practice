import { describe, expect, it } from 'vitest'
import { formatIsoDate, formatIsoDateTime } from './dates'

describe('formatIsoDate', () => {
  it('formats a date-only value', () => {
    expect(formatIsoDate('2026-12-03')).toBe('03.12.2026')
  })

  it('returns malformed input unchanged', () => {
    expect(formatIsoDate('2026-12')).toBe('2026-12')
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
