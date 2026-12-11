import { useTranslation } from 'react-i18next'
import i18n, { ensureLocale, SUPPORTED_LOCALES, type Locale } from '@/i18n'

const LANGUAGE_NAMES: Record<Locale, string> = {
  ru: 'Русский',
  kk: 'Қазақша',
  en: 'English',
}

/** Persists the choice through the i18n languageChanged handler. */
export function LanguageSwitcher() {
  const { t, i18n: instance } = useTranslation()

  return (
    <select
      aria-label={t('common.language')}
      className="rounded-md border bg-background px-2 py-1 text-xs text-muted-foreground"
      value={instance.resolvedLanguage ?? instance.language}
      onChange={(event) => {
        const locale = event.target.value as Locale
        void ensureLocale(locale).then(() => i18n.changeLanguage(locale))
      }}
    >
      {SUPPORTED_LOCALES.map((locale) => (
        <option key={locale} value={locale}>
          {LANGUAGE_NAMES[locale]}
        </option>
      ))}
    </select>
  )
}
