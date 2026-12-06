import { currentLocale } from '@/i18n'

const UNITS: Array<[Intl.RelativeTimeFormatUnit, number]> = [
  ['year', 31_536_000],
  ['month', 2_592_000],
  ['week', 604_800],
  ['day', 86_400],
  ['hour', 3_600],
  ['minute', 60],
  ['second', 1],
]

export function relativeTime(iso: string | null, nowMs: number = Date.now()): string {
  if (!iso) return ''

  const target = new Date(iso).getTime()
  if (Number.isNaN(target)) return ''

  const seconds = Math.round((target - nowMs) / 1000)
  const absolute = Math.abs(seconds)
  const formatter = new Intl.RelativeTimeFormat(currentLocale(), { numeric: 'auto' })

  for (const [unit, size] of UNITS) {
    if (absolute >= size) {
      return formatter.format(Math.round(seconds / size), unit)
    }
  }

  return formatter.format(0, 'second')
}
