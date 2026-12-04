import type { Role } from '../api/rolesApi'

export type PermissionMatrixState = 'editable' | 'locked' | 'legacy'

/**
 * One of three checkbox states for a (role, permission) pair in the matrix
 * (092). The grantable set comes from the server (`Role.grantable_permissions`),
 * never from a client-side rule table.
 *
 * - `editable` — the permission may be granted and revoked freely;
 * - `locked` — the permission cannot be granted and is not granted: the
 *   checkbox stays disabled;
 * - `legacy` — the permission is granted but no longer allowed by the current
 *   rules: it can only be removed, not re-added.
 *
 * `currentPermissions` is the draft state for the role (unsaved changes
 * included), so a legacy checkbox that was just unchecked becomes `locked`.
 */
export function permissionMatrixState(
  role: Role,
  permission: string,
  currentPermissions: string[],
): PermissionMatrixState {
  const granted = currentPermissions.includes(permission)

  if (role.grantable_permissions.includes(permission)) {
    return 'editable'
  }

  return granted ? 'legacy' : 'locked'
}
