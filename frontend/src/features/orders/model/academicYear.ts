import { localIsoDate } from '@/lib/dates'
import type { AcademicYearOption } from './remoteOptions'

/**
 * The academic year that contains today, otherwise the newest configured one.
 * New orders default to it once the reference list has loaded.
 */
export function currentAcademicYear(
  years: AcademicYearOption[],
  today: string = localIsoDate(),
): string | null {
  const active = years.find(
    (year) =>
      year.starts_on !== null &&
      year.ends_on !== null &&
      year.starts_on <= today &&
      today <= year.ends_on,
  )

  if (active) {
    return active.year
  }

  const latest = [...years].sort((left, right) => right.year.localeCompare(left.year))[0]

  return latest?.year ?? null
}
