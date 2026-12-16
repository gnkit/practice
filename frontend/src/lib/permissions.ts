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
  auditView: 'audit.view',
  ordersView: 'orders.view',
  ordersManage: 'orders.manage',
  ordersApprove: 'orders.approve',
  assignmentsManage: 'assignments.manage',
  diariesView: 'diaries.view',
  diariesManage: 'diaries.manage',
  diariesManagePastSubmission: 'diaries.manage_past_submission',
  diariesExtendSubmission: 'diaries.extend_submission',
  reportsView: 'reports.view',
  reportsExport: 'reports.export',
} as const

export type Permission = (typeof PERMISSIONS)[keyof typeof PERMISSIONS]
