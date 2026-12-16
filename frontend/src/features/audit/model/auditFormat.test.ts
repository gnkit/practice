import { describe, expect, it } from 'vitest'
import { formatAuditDateTime } from './auditFormat'

describe('formatAuditDateTime', () => {
  it('formats timestamps in Asia/Almaty regardless of the runtime timezone', () => {
    const formatted = formatAuditDateTime('2026-12-16T20:00:00Z', 'ru')

    expect(formatted).toContain('17.12.2026')
    expect(formatted).toContain('01:00:00')
  })

  it('renders null as a dash and keeps malformed values', () => {
    expect(formatAuditDateTime(null, 'ru')).toBe('—')
    expect(formatAuditDateTime('not-a-date', 'ru')).toBe('not-a-date')
  })
})
