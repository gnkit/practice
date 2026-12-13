import type { AdminUser } from '@/features/users/api/usersApi'

/**
 * "Макарова Елена Александровна" → "Макарова Е.А."
 * Keeps a single-word name as is.
 */
export function shortName(fullName: string): string {
  const parts = fullName.trim().split(/\s+/).filter(Boolean)

  if (parts.length <= 1) {
    return fullName.trim()
  }

  const [last, ...rest] = parts
  const initials = rest.map((part) => `${part.charAt(0).toUpperCase()}.`).join('')

  return `${last} ${initials}`
}

/**
 * Supervisor cell for the order table: «Фамилия И.О.» plus the degree and the
 * academic title (fallback — the position). Full wording, matching the data
 * imported from teachers.xls.
 */
export function composeSupervisorLabel(
  user: Pick<AdminUser, 'full_name'> &
    Partial<Pick<AdminUser, 'degree' | 'academic_title' | 'position'>>,
): string {
  const details = [user.degree, user.academic_title]
    .map((value) => (value ?? '').trim())
    .filter((value) => value !== '')

  const suffix = details.length > 0 ? details.join(', ') : (user.position ?? '').trim()

  return suffix === '' ? shortName(user.full_name) : `${shortName(user.full_name)}\n${suffix}`
}
