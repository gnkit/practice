import { describe, expect, it } from 'vitest'
import { PERMISSIONS } from '@/lib/permissions'
import en from './locales/en.json'
import kk from './locales/kk.json'
import ru from './locales/ru.json'

/**
 * The catalogs guard themselves: every key is present in all three locales,
 * placeholders match, and every key is reachable from the SPA source.
 * `t()` silently falls back to the raw key, so a typo would only surface in
 * the UI — this test fails the build instead.
 */
const LOCALES = ['ru', 'kk', 'en'] as const
type Flat = Record<string, string>

function flatten(value: Record<string, unknown>, prefix = '', target: Flat = {}): Flat {
  for (const [name, child] of Object.entries(value)) {
    const key = prefix ? `${prefix}.${name}` : name
    if (child !== null && typeof child === 'object') {
      flatten(child as Record<string, unknown>, key, target)
    } else {
      target[key] = String(child)
    }
  }
  return target
}

const catalogs = {
  ru: flatten(ru as unknown as Record<string, unknown>),
  kk: flatten(kk as unknown as Record<string, unknown>),
  en: flatten(en as unknown as Record<string, unknown>),
}
const keys = Object.keys(catalogs.ru)
const allKeys = new Set(keys)

const sources = import.meta.glob('/src/**/*.{ts,tsx}', {
  query: '?raw',
  import: 'default',
  eager: true,
}) as Record<string, string>

const files = Object.entries(sources).filter(
  ([path]) => !path.includes('/i18n/') && !path.endsWith('.test.ts') && !path.endsWith('.test.tsx'),
)

// The negative lookbehind of the school variant skips `i18n.t(` — allow the
// optional receiver explicitly so pure helpers are covered too.
const LITERAL = /(?<![\w.$])(?:i18n\.)?t\(\s*'([^']+)'/g
const TEMPLATE = /(?<![\w.$])(?:i18n\.)?t\(\s*`([^`]*)`/g
/** Keys passed to helpers (`error('orders.validation.required')`, `LABELS[key]`). */
const KEY_LIKE = /'([a-z][a-zA-Z0-9_]*(?:\.[a-zA-Z0-9_]+)+)'/g

/** Technical codes and storage keys, not translation keys. */
const NON_KEYS = new Set<string>([...Object.values(PERMISSIONS), 'practice.active_role'])
/** `roles.${name}` is assembled in auth/model/roles.ts before `i18n.t(key)`. */
const DYNAMIC_PREFIXES = ['roles.']

function templateToRegex(template: string): RegExp {
  const parts = template
    .split(/\$\{[^}]*\}/)
    .map((part) => part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'))

  return new RegExp(`^${parts.join('.+')}$`)
}

function placeholders(value: string): string[] {
  return [...new Set(value.match(/\{\{[^{}]+\}\}/g) ?? [])].sort()
}

const used = new Set(
  files.flatMap(([, source]) => [...source.matchAll(LITERAL)].map((match) => match[1]!)),
)
const keyLike = new Set(
  files
    .flatMap(([, source]) => [...source.matchAll(KEY_LIKE)].map((match) => match[1]!))
    .filter((key) => !NON_KEYS.has(key)),
)
const templates = files
  .flatMap(([, source]) => [...source.matchAll(TEMPLATE)].map((match) => match[1]!))
  .filter((template) => template.includes('${'))

const matchesTemplate = (key: string): boolean =>
  templates.some((template) => templateToRegex(template).test(key))

describe('i18n catalogs', () => {
  it('has the same non-empty keys in ru, kk and en', () => {
    const problems: string[] = []

    for (const locale of LOCALES) {
      const catalog = catalogs[locale]
      for (const key of keys) {
        if (!(key in catalog)) problems.push(`${locale}: missing ${key}`)
      }
      for (const key of Object.keys(catalog)) {
        if (!allKeys.has(key)) problems.push(`${locale}: extra ${key}`)
        if (catalog[key]!.trim() === '') problems.push(`${locale}: empty ${key}`)
      }
    }

    expect(problems).toEqual([])
  })

  it('uses the same {{placeholders}} for every key in all locales', () => {
    const mismatched = keys.filter((key) => {
      const expected = placeholders(catalogs.ru[key]! ?? '').join('|')
      return LOCALES.some(
        (locale) => placeholders(catalogs[locale][key] ?? '').join('|') !== expected,
      )
    })

    expect(mismatched).toEqual([])
  })
})

describe('translation key usage', () => {
  it('resolves every literal t() and i18n.t() key', () => {
    expect([...used].filter((key) => !allKeys.has(key)).sort()).toEqual([])
  })

  it('resolves every key-like literal used by helpers', () => {
    expect([...keyLike].filter((key) => !allKeys.has(key) && !matchesTemplate(key)).sort()).toEqual(
      [],
    )
  })

  it('matches at least one key for every dynamic t() template', () => {
    expect(
      templates.filter((template) => !keys.some((key) => templateToRegex(template).test(key))),
    ).toEqual([])
  })

  it('has no orphan keys', () => {
    const orphans = keys.filter(
      (key) =>
        !used.has(key) &&
        !keyLike.has(key) &&
        !matchesTemplate(key) &&
        !DYNAMIC_PREFIXES.some((prefix) => key.startsWith(prefix)),
    )

    expect(orphans).toEqual([])
  })
})
