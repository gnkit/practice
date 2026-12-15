/**
 * Server events carry translation keys, never localized text. Keeping the
 * allowed keys in one place gives the bell a safe fallback for unknown data
 * and lets the catalog guard see every key used by the SPA.
 */
export const NOTIFICATION_KEYS = {
  weekSubmitted: 'notifications.weekSubmitted',
  weekChecked: 'notifications.weekChecked',
  weekReturned: 'notifications.weekReturned',
  schoolConfirmed: 'notifications.schoolConfirmed',
  gradePublished: 'notifications.gradePublished',
  slaDueSoon: 'notifications.slaDueSoon',
  slaOverdue: 'notifications.slaOverdue',
  slaDigest: 'notifications.slaDigest',
  orderSubmitted: 'notifications.orderSubmitted',
  orderApproved: 'notifications.orderApproved',
  orderReturned: 'notifications.orderReturned',
  orderSigned: 'notifications.orderSigned',
  orderWithdrawn: 'notifications.orderWithdrawn',
  orderReopened: 'notifications.orderReopened',
  orderReverted: 'notifications.orderReverted',
  fallback: 'notifications.fallback',
} as const

export const NOTIFICATION_ROLE_KEYS = {
  student: 'notifications.roleStudent',
  school: 'notifications.roleSchool',
  pps: 'notifications.rolePps',
} as const

export type NotificationResponsibility = keyof typeof NOTIFICATION_ROLE_KEYS

export function notificationKey(key: string): string {
  const known = Object.values(NOTIFICATION_KEYS) as readonly string[]

  return known.includes(key) ? key : NOTIFICATION_KEYS.fallback
}

export function notificationRoleKey(responsibility: string): string | null {
  return responsibility in NOTIFICATION_ROLE_KEYS
    ? NOTIFICATION_ROLE_KEYS[responsibility as NotificationResponsibility]
    : null
}
