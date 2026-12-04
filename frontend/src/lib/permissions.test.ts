import { describe, expect, it } from 'vitest'
import { PERMISSIONS } from './permissions'

describe('PERMISSIONS', () => {
  it('keeps unique snake_case catalog keys', () => {
    const values = Object.values(PERMISSIONS)

    expect(new Set(values).size).toBe(values.length)

    for (const value of values) {
      expect(value).toMatch(/^[a-z_]+\.[a-z_]+$/)
    }
  })

  it('exposes the 093 narrow submission permission', () => {
    expect(PERMISSIONS.diariesExtendSubmission).toBe('diaries.extend_submission')
    expect(PERMISSIONS.diariesView).toBe('diaries.view')
    expect(PERMISSIONS.diariesManage).toBe('diaries.manage')
  })
})
