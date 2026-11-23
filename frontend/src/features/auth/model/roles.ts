export const externalReviewerRoles = ['subject_teacher', 'class_teacher'] as const

/**
 * Human label for a role. Labels come from the API (`role_labels`), which is
 * built from config/permissions.php on the server, so there is a single source
 * of truth. Unknown roles fall back to their raw name, which is what an admin
 * typed when creating a custom role.
 */
export function roleLabel(role: string, labels?: Record<string, string>): string {
  return labels?.[role] ?? role
}

export function isExternalReviewer(roles: string[]): boolean {
  return roles.some((role) => (externalReviewerRoles as readonly string[]).includes(role))
}
