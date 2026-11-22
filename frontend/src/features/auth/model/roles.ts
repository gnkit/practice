export const roleLabels: Record<string, string> = {
  admin: 'Администратор',
  dean: 'Декан',
  department_head: 'Заведующий кафедрой',
  student: 'Студент',
  teacher: 'Преподаватель',
  subject_teacher: 'Внешний преподаватель (предмет)',
  class_teacher: 'Внешний преподаватель (группа)',
  umo: 'УМО',
  ccibp: 'ЦКиБП',
}

export const externalReviewerRoles = ['subject_teacher', 'class_teacher'] as const

export function roleLabel(role: string): string {
  return roleLabels[role] ?? role
}

export function isExternalReviewer(roles: string[]): boolean {
  return roles.some((role) => (externalReviewerRoles as readonly string[]).includes(role))
}
