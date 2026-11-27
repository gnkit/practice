import i18n from '@/i18n'

export const externalReviewerRoles = ['subject_teacher', 'class_teacher'] as const

/**
 * Human label for a role. System roles are translated from the local catalogs;
 * custom roles fall back to the label supplied by the API (`role_labels`, built
 * server-side) and finally to the raw role name.
 */
export function roleLabel(role: string, labels?: Record<string, string>): string {
  const key = `roles.${role}`

  if (i18n.exists(key)) {
    return i18n.t(key)
  }

  return labels?.[role] ?? role
}

export function isExternalReviewer(roles: string[]): boolean {
  return roles.some((role) => (externalReviewerRoles as readonly string[]).includes(role))
}
