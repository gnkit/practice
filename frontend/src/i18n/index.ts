import type { QueryClient } from '@tanstack/react-query'
import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import ru from './locales/ru.json'

export const LOCALE_STORAGE_KEY = 'practice.locale'
export const SUPPORTED_LOCALES = ['ru', 'kk', 'en'] as const
export type Locale = (typeof SUPPORTED_LOCALES)[number]
export const DEFAULT_LOCALE: Locale = 'ru'

const LOADERS: Record<Exclude<Locale, 'ru'>, () => Promise<{ default: object }>> = {
  kk: () => import('./locales/kk.json'),
  en: () => import('./locales/en.json'),
}

const loaded = new Set<Locale>(['ru'])

/** Loads a non-default catalog once; ru is always in the initial bundle. */
export async function ensureLocale(locale: Locale): Promise<void> {
  if (locale === 'ru' || loaded.has(locale)) {
    return
  }

  const module = await LOADERS[locale]()
  i18n.addResourceBundle(locale, 'translation', module.default, true, true)
  loaded.add(locale)
}

// Every caller (switcher, tests, boot) goes through the lazy loader; this
// keeps the kk/en catalogs out of the initial bundle.
const changeLanguage = i18n.changeLanguage.bind(i18n)
i18n.changeLanguage = (async (
  lng?: string | undefined,
  callback?: ((error: Error | null, t: (key: string) => string) => void) | undefined,
) => {
  if (typeof lng === 'string') {
    await ensureLocale(resolveLocale(lng))
  }

  return changeLanguage(lng, callback)
}) as typeof i18n.changeLanguage

export function isLocale(value: unknown): value is Locale {
  return typeof value === 'string' && (SUPPORTED_LOCALES as readonly string[]).includes(value)
}

/** Unsupported (or absent) locales always resolve to Russian. */
export function resolveLocale(value: string | null | undefined): Locale {
  return isLocale(value) ? value : DEFAULT_LOCALE
}

function storedLocale(): string | null {
  if (typeof localStorage === 'undefined') {
    return null
  }

  return localStorage.getItem(LOCALE_STORAGE_KEY)
}

export function initialLocale(): Locale {
  return resolveLocale(storedLocale())
}

export function currentLocale(): Locale {
  return resolveLocale(i18n.resolvedLanguage ?? i18n.language)
}

function applyDocumentLang(locale: Locale): void {
  if (typeof document !== 'undefined') {
    document.documentElement.lang = locale
  }
}

function persistLocale(locale: Locale): void {
  if (typeof localStorage !== 'undefined') {
    localStorage.setItem(LOCALE_STORAGE_KEY, locale)
  }
}

const initPromise = i18n.use(initReactI18next).init({
  resources: {
    ru: { translation: ru },
  },
  lng: initialLocale(),
  fallbackLng: DEFAULT_LOCALE,
  supportedLngs: [...SUPPORTED_LOCALES],
  interpolation: { escapeValue: false },
})

/**
 * The app must not render before the stored kk/en catalog is in memory, or
 * the first paint shows Russian keys for a non-Russian user.
 */
export const i18nReady = initPromise.then(async (): Promise<void> => {
  const locale = initialLocale()
  await ensureLocale(locale)

  if (i18n.language !== locale) {
    await i18n.changeLanguage(locale)
  }
})

applyDocumentLang(currentLocale())

i18n.on('languageChanged', (language) => {
  const locale = resolveLocale(language)
  applyDocumentLang(locale)
  persistLocale(locale)
})

/**
 * Server-provided strings (reference names, role labels) live in the query
 * cache. They must be refetched when the locale changes, otherwise the user
 * keeps seeing the previous language until a manual reload.
 */
export function invalidateOnLocaleChange(queryClient: QueryClient): () => void {
  const handler = (): void => {
    void queryClient.invalidateQueries()
  }

  i18n.on('languageChanged', handler)

  return () => i18n.off('languageChanged', handler)
}

export default i18n
