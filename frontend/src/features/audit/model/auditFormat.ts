export const AUDIT_TIMEZONE = 'Asia/Almaty'

export const ENTITY_TYPE_SUGGESTIONS = [
  'App\\Models\\Order',
  'App\\Models\\User',
  'App\\Models\\Role',
  'App\\Models\\Diary',
  'App\\Models\\Institution',
  'App\\Models\\Assignment',
  'App\\Models\\ImportBatch',
  'system',
] as const

export function formatAuditDateTime(value: string | null, locale: string): string {
  if (value === null || value === '') {
    return '—'
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return value
  }

  return new Intl.DateTimeFormat(locale, {
    timeZone: AUDIT_TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  }).format(date)
}

export function formatAuditEntity(entityType: string, entityId: number | null): string {
  const shortName = entityType.includes('\\')
    ? (entityType.split('\\').pop() ?? entityType)
    : entityType

  return entityId === null ? shortName : `${shortName} #${entityId}`
}

export function prettyJson(value: Record<string, unknown> | null): string | null {
  if (value === null) {
    return null
  }

  return JSON.stringify(value, null, 2)
}
