import { QueryClient } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import i18n, {
  currentLocale,
  DEFAULT_LOCALE,
  initialLocale,
  invalidateOnLocaleChange,
  isLocale,
  LOCALE_STORAGE_KEY,
  resolveLocale,
} from './index'

describe('resolveLocale', () => {
  it('keeps supported locales', () => {
    expect(resolveLocale('ru')).toBe('ru')
    expect(resolveLocale('kk')).toBe('kk')
    expect(resolveLocale('en')).toBe('en')
  })

  it('falls back to russian for unsupported or absent values', () => {
    expect(resolveLocale('kz')).toBe('ru')
    expect(resolveLocale('kk-KZ')).toBe('ru')
    expect(resolveLocale('fr')).toBe('ru')
    expect(resolveLocale('en-US')).toBe('ru')
    expect(resolveLocale('')).toBe('ru')
    expect(resolveLocale(null)).toBe('ru')
    expect(resolveLocale(undefined)).toBe('ru')
  })
})

describe('isLocale', () => {
  it('accepts only the three supported locales', () => {
    expect(isLocale('kk')).toBe(true)
    expect(isLocale('kz')).toBe(false)
    expect(isLocale(42)).toBe(false)
  })
})

describe('initialLocale', () => {
  beforeEach(() => {
    localStorage.clear()
  })

  it('defaults to russian', () => {
    expect(initialLocale()).toBe('ru')
  })

  it('reads a stored locale and ignores an unsupported one', () => {
    localStorage.setItem(LOCALE_STORAGE_KEY, 'kk')
    expect(initialLocale()).toBe('kk')

    localStorage.setItem(LOCALE_STORAGE_KEY, 'kz')
    expect(initialLocale()).toBe('ru')

    localStorage.setItem(LOCALE_STORAGE_KEY, 'fr')
    expect(initialLocale()).toBe('ru')
  })
})

describe('currentLocale', () => {
  beforeEach(async () => {
    await i18n.changeLanguage(DEFAULT_LOCALE)
  })

  it('follows the active i18n language', async () => {
    await i18n.changeLanguage('kk')
    expect(currentLocale()).toBe('kk')

    await i18n.changeLanguage('kz')
    expect(currentLocale()).toBe('ru')

    await i18n.changeLanguage(DEFAULT_LOCALE)
  })
})

describe('invalidateOnLocaleChange', () => {
  beforeEach(async () => {
    await i18n.changeLanguage(DEFAULT_LOCALE)
  })

  it('invalidates cached server strings on a language switch and stops on off()', async () => {
    const queryClient = new QueryClient()
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries').mockResolvedValue(undefined)
    const off = invalidateOnLocaleChange(queryClient)

    await i18n.changeLanguage('en')

    expect(invalidate).toHaveBeenCalledOnce()

    off()

    await i18n.changeLanguage('kk')

    expect(invalidate).toHaveBeenCalledOnce()
  })
})

describe('order checklist translations', () => {
  const keys = [
    'header',
    'sections',
    'academicYear',
    'approvalRoute',
    'sectionDates',
    'groupEmpty',
    'studentLabels',
    'studentPlaceTutor',
    'studentDuplicate',
    'sectionEmpty',
  ] as const

  it.each(['ru', 'kk', 'en'] as const)('resolves every checklist key for %s', async (locale) => {
    await i18n.changeLanguage(locale)

    for (const key of keys) {
      const fullKey = `orders.editor.checklist.${key}`
      expect(i18n.t(fullKey)).not.toBe(fullKey)
      expect(i18n.t(fullKey).trim()).not.toBe('')
    }

    await i18n.changeLanguage(DEFAULT_LOCALE)
  })
})
