import { PERMISSIONS } from '@/lib/permissions'

export function canReadReference(permissions: string[]): boolean {
  return permissions.includes(PERMISSIONS.referenceView)
}

export function canManageReference(permissions: string[]): boolean {
  return permissions.includes(PERMISSIONS.referenceManage)
}
