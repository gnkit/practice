import { beforeEach, describe, expect, it } from 'vitest'
import i18n, { DEFAULT_LOCALE } from '@/i18n'
import { roleLabel } from './roles'

describe('roleLabel', () => {
  beforeEach(async () => {
    await i18n.changeLanguage(DEFAULT_LOCALE)
  })

  it('uses the translated label for a system role', async () => {
    await i18n.changeLanguage('en')

    expect(roleLabel('student', { student: 'ignored' })).toBe('Student')
  })

  it('falls back to the API label for a custom role', () => {
    expect(roleLabel('bookkeeper', { bookkeeper: 'Бухгалтер' })).toBe('Бухгалтер')
  })

  it('falls back to the raw name when nothing else is known', () => {
    expect(roleLabel('mystery')).toBe('mystery')
  })
})
