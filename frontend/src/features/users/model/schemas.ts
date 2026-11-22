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

const optionalText = z.string().trim().max(255).optional()

export const userProfileSchema = z.object({
  last_name: z.string().trim().max(255).optional(),
  first_name: z.string().trim().max(255).optional(),
  middle_name: z.string().trim().max(255).optional(),
  email: z.union([z.literal(''), z.email('Некорректный email')]).optional(),
  phone: z.string().trim().max(32).optional(),
  position: optionalText,
  organization_name: optionalText,
  faculty_id: z.string().optional(),
  department_id: z.string().optional(),
  group_id: z.string().optional(),
})

export const ownProfileSchema = z.object({
  email: z.union([z.literal(''), z.email('Некорректный email')]).optional(),
  phone: z.string().trim().max(32).optional(),
})

export type UserProfileValues = z.infer<typeof userProfileSchema>
export type OwnProfileValues = z.infer<typeof ownProfileSchema>

function toNullableId(value: string | undefined): number | null {
  if (!value) {
    return null
  }

  const parsed = Number(value)

  return Number.isFinite(parsed) ? parsed : null
}

export function buildProfilePayload(values: UserProfileValues) {
  return {
    last_name: values.last_name ? values.last_name : null,
    first_name: values.first_name ? values.first_name : null,
    middle_name: values.middle_name ? values.middle_name : null,
    email: values.email ? values.email : null,
    phone: values.phone ? values.phone : null,
    position: values.position ? values.position : null,
    organization_name: values.organization_name ? values.organization_name : null,
    faculty_id: toNullableId(values.faculty_id),
    department_id: toNullableId(values.department_id),
    group_id: toNullableId(values.group_id),
  }
}

export const createUserSchema = z
  .object({
    iin: z
      .string()
      .trim()
      .regex(/^\d{12}$/, 'ИИН состоит из 12 цифр'),
    last_name: z.string().trim().min(1, 'Обязательное поле'),
    first_name: z.string().trim().min(1, 'Обязательное поле'),
    middle_name: z.string().trim().max(255).optional(),
    role: z.string().min(1, 'Выберите роль'),
    email: z.union([z.literal(''), z.email('Некорректный email')]).optional(),
    phone: z.string().trim().max(32).optional(),
    position: optionalText,
    organization_name: optionalText,
    faculty_id: z.string().optional(),
    department_id: z.string().optional(),
    group_id: z.string().optional(),
  })
  .refine(
    (values) =>
      !['subject_teacher', 'class_teacher'].includes(values.role) ||
      Boolean(values.organization_name && values.organization_name.trim() !== ''),
    {
      path: ['organization_name'],
      message: 'Для внешнего преподавателя укажите организацию',
    },
  )

export type CreateUserValues = z.infer<typeof createUserSchema>

export function buildCreateUserPayload(values: CreateUserValues) {
  return {
    iin: values.iin,
    role: values.role,
    ...buildProfilePayload(values),
  }
}
