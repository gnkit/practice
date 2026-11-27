import { act, renderHook } from '@testing-library/react'
import { beforeEach, describe, expect, it } from 'vitest'
import i18n, { DEFAULT_LOCALE } from '@/i18n'
import { useRoleLabel } from './useRoleLabel'

describe('useRoleLabel', () => {
  beforeEach(async () => {
    await i18n.changeLanguage(DEFAULT_LOCALE)
  })

  it('recomputes the label when the language changes', async () => {
    const { result } = renderHook(() => useRoleLabel())

    expect(result.current('student')).toBe('Студент')

    await act(async () => {
      await i18n.changeLanguage('en')
    })

    expect(result.current('student')).toBe('Student')
  })

  it('keeps the API label for custom roles', () => {
    const { result } = renderHook(() => useRoleLabel())

    expect(result.current('bookkeeper', { bookkeeper: 'Бухгалтер' })).toBe('Бухгалтер')
  })
})
