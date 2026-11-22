export const referenceReaderRoles = ['admin', 'umo', 'dean', 'department_head', 'ccibp']
export const referenceWriterRoles = ['admin', 'umo']

export function canReadReference(roles: string[]): boolean {
  return roles.some((role) => referenceReaderRoles.includes(role))
}

export function canManageReference(roles: string[]): boolean {
  return roles.some((role) => referenceWriterRoles.includes(role))
}
