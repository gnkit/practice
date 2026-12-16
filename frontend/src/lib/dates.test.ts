import { describe, expect, it } from 'vitest'
import {
  addDaysIso,
  formatIsoDate,
  formatIsoDateTime,
  isoDateInTimeZone,
  isoToLocalDate,
  localDateToIso,
  nextMondayIso,
} from './dates'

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

describe('isoToLocalDate and localDateToIso', () => {
  it('parses an ISO date into a local noon Date', () => {
    const date = isoToLocalDate('2026-02-08')

    expect(date).not.toBeNull()
    expect(date?.getFullYear()).toBe(2026)
    expect(date?.getMonth()).toBe(1)
    expect(date?.getDate()).toBe(8)
    expect(date?.getHours()).toBe(12)
  })

  it('round-trips a year boundary without shifting the day', () => {
    expect(localDateToIso(isoToLocalDate('2025-12-31')!)).toBe('2025-12-31')
    expect(localDateToIso(isoToLocalDate('2026-01-01')!)).toBe('2026-01-01')
  })

  it('round-trips a DST transition date', () => {
    const before = new Date(2026, 2, 8, 12)
    const after = new Date(2026, 10, 1, 12)

    expect(localDateToIso(before)).toBe('2026-03-08')
    expect(localDateToIso(after)).toBe('2026-11-01')
  })

  it('does not use UTC ISO conversion for local dates', () => {
    const local = new Date(2026, 0, 1, 0, 30)

    expect(localDateToIso(local)).toBe('2026-01-01')
  })

  it('returns null for malformed values', () => {
    expect(isoToLocalDate('2026-02')).toBeNull()
    expect(isoToLocalDate('')).toBeNull()
  })
})

describe('isoDateInTimeZone', () => {
  it('uses the requested timezone across a calendar-day boundary', () => {
    const instant = new Date('2026-12-16T20:00:00Z')

    expect(isoDateInTimeZone('Asia/Almaty', instant)).toBe('2026-12-17')
    expect(isoDateInTimeZone('UTC', instant)).toBe('2026-12-16')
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

describe('nextMondayIso', () => {
  it('moves Friday to the following Monday', () => {
    expect(nextMondayIso('2026-09-25')).toBe('2026-09-28')
  })

  it('moves Sunday to the next day', () => {
    expect(nextMondayIso('2026-09-27')).toBe('2026-09-28')
  })

  it('moves Monday a full week forward', () => {
    expect(nextMondayIso('2026-09-28')).toBe('2026-10-05')
  })

  it('moves Thursday to the following Monday', () => {
    expect(nextMondayIso('2026-09-24')).toBe('2026-09-28')
  })

  it('returns malformed input unchanged', () => {
    expect(nextMondayIso('2026-09')).toBe('2026-09')
  })
})
