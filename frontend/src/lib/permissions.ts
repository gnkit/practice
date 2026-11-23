/**
 * Permission keys checked by the SPA. The catalog itself lives in
 * config/permissions.php; this list only prevents typos in UI checks.
 */
export const PERMISSIONS = {
  referenceView: 'reference.view',
  referenceManage: 'reference.manage',
  usersView: 'users.view',
  usersViewAll: 'users.view_all',
  usersManage: 'users.manage',
  usersImport: 'users.import',
  rolesView: 'roles.view',
  rolesManage: 'roles.manage',
} as const

export type Permission = (typeof PERMISSIONS)[keyof typeof PERMISSIONS]
