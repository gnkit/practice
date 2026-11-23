export function canReadReference(permissions: string[]): boolean {
  return permissions.includes('reference.view')
}

export function canManageReference(permissions: string[]): boolean {
  return permissions.includes('reference.manage')
}
