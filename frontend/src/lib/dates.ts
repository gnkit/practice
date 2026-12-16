export function formatIsoDate(value: string): string {
  const [year, month, day] = value.split('-')

  if (!year || !month || !day) {
    return value
  }

  return `${day}.${month}.${year}`
}

export function addDaysIso(value: string, days: number): string {
  const [year, month, day] = value.split('-').map(Number)

  if (!year || !month || !day) {
    return value
  }

  const date = new Date(Date.UTC(year, month - 1, day + days))

  return date.toISOString().slice(0, 10)
}

/**
 * First Monday strictly after the given date: Friday + 3, Sunday + 1,
 * Monday + 7. Added practice weeks follow the legacy Monday–Sunday rhythm.
 */
export function nextMondayIso(value: string): string {
  const [year, month, day] = value.split('-').map(Number)

  if (!year || !month || !day) {
    return value
  }

  const weekday = new Date(Date.UTC(year, month - 1, day)).getUTCDay()
  // Sunday 0 → 1, Monday 1 → 7, Tuesday 2 → 6, …, Saturday 6 → 2.
  const delta = weekday === 1 ? 7 : (8 - weekday) % 7 || 7

  return addDaysIso(value, delta)
}

export function isoToLocalDate(value: string): Date | null {
  const [year, month, day] = value.split('-').map(Number)

  if (!year || !month || !day) {
    return null
  }

  // Noon avoids DST and midnight edge cases; the local components stay stable.
  return new Date(year, month - 1, day, 12, 0, 0)
}

export function localDateToIso(value: Date): string {
  const pad = (part: number) => String(part).padStart(2, '0')

  return `${value.getFullYear()}-${pad(value.getMonth() + 1)}-${pad(value.getDate())}`
}

/**
 * Today (or another day) as an ISO date in the browser's local timezone.
 * Used by date defaults and form schemas; `addDaysIso` handles string shifts.
 */
export function localIsoDate(offsetDays = 0): string {
  const date = new Date()
  date.setDate(date.getDate() + offsetDays)

  return localDateToIso(date)
}

/**
 * An instant's calendar date in the given IANA timezone (`YYYY-MM-DD`).
 * Used where the backend interprets dates in a fixed app timezone.
 */
export function isoDateInTimeZone(timeZone: string, date: Date = new Date()): string {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(date)
  const part = (type: string) => parts.find((item) => item.type === type)?.value ?? ''

  return `${part('year')}-${part('month')}-${part('day')}`
}

export function formatIsoDateTime(value: string): string {
  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return value
  }

  const pad = (part: number) => String(part).padStart(2, '0')

  return formatIsoDate(`${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`)
}
