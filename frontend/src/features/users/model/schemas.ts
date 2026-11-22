import { z } from 'zod'

export const roleChangeSchema = z.object({
  role: z.string().min(1, 'Выберите роль'),
  reason: z
    .string()
    .trim()
    .min(5, 'Опишите причину, минимум 5 символов')
    .max(500, 'Не больше 500 символов'),
})

export type RoleChangeValues = z.infer<typeof roleChangeSchema>

export const usersReaderRoles = ['admin', 'umo', 'dean', 'department_head']

export function canReadUsers(roles: string[]): boolean {
  return roles.some((role) => usersReaderRoles.includes(role))
}

export function canManageUsers(roles: string[]): boolean {
  return roles.includes('admin')
}
