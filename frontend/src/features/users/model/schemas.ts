import { z } from 'zod'
import i18n from '@/i18n'
import { PERMISSIONS } from '@/lib/permissions'

export const roleChangeSchema = z.object({
  roles: z.array(z.string()).min(1, { error: () => i18n.t('users.validation.chooseRole') }),
  reason: z
    .string()
    .trim()
    .min(5, { error: () => i18n.t('users.validation.reasonMin') })
    .max(500, { error: () => i18n.t('users.validation.reasonMax') }),
})

export type RoleChangeValues = z.infer<typeof roleChangeSchema>

export function canReadUsers(permissions: string[]): boolean {
  return permissions.includes(PERMISSIONS.usersView)
}

export function canManageUsers(permissions: string[]): boolean {
  return permissions.includes(PERMISSIONS.usersManage)
}

const emailSchema = z.union([
  z.literal(''),
  z.email({ error: () => i18n.t('users.validation.invalidEmail') }),
])

export const userProfileSchema = z.object({
  last_name: z.string().trim().max(255).optional(),
  first_name: z.string().trim().max(255).optional(),
  middle_name: z.string().trim().max(255).optional(),
  email: emailSchema.optional(),
  faculty_id: z.string().optional(),
  department_id: z.string().optional(),
  program_id: z.string().optional(),
  program_group_id: z.string().optional(),
  group_id: z.string().optional(),
  institution_id: z.string().optional(),
  course: z.string().optional(),
})

export const ownProfileSchema = z.object({
  email: emailSchema.optional(),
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
    faculty_id: toNullableId(values.faculty_id),
    department_id: toNullableId(values.department_id),
    program_id: toNullableId(values.program_id),
    program_group_id: toNullableId(values.program_group_id),
    group_id: toNullableId(values.group_id),
    institution_id: toNullableId(values.institution_id),
    course: toNullableId(values.course),
  }
}

export const createUserSchema = z.object({
  iin: z
    .string()
    .trim()
    .regex(/^\d{12}$/, { error: () => i18n.t('users.validation.iinDigits') }),
  last_name: z
    .string()
    .trim()
    .min(1, { error: () => i18n.t('users.validation.required') }),
  first_name: z
    .string()
    .trim()
    .min(1, { error: () => i18n.t('users.validation.required') }),
  middle_name: z.string().trim().max(255).optional(),
  roles: z.array(z.string()).min(1, { error: () => i18n.t('users.validation.chooseRole') }),
  email: emailSchema.optional(),
  faculty_id: z.string().optional(),
  department_id: z.string().optional(),
  program_id: z.string().optional(),
  program_group_id: z.string().optional(),
  group_id: z.string().optional(),
  institution_id: z.string().optional(),
  course: z.string().optional(),
})

export type CreateUserValues = z.infer<typeof createUserSchema>

export function buildCreateUserPayload(values: CreateUserValues) {
  return {
    iin: values.iin,
    roles: values.roles,
    ...buildProfilePayload(values),
  }
}
