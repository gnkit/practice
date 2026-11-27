import { z } from 'zod'
import i18n from '@/i18n'

export const createRoleSchema = z.object({
  name: z
    .string()
    .trim()
    .min(2, { error: () => i18n.t('roles.validation.minChars') })
    .max(60, { error: () => i18n.t('roles.validation.maxChars') })
    .regex(/^[\p{L}\p{N}][\p{L}\p{N} _-]*$/u, {
      error: () => i18n.t('roles.validation.allowedChars'),
    }),
})

export type CreateRoleValues = z.infer<typeof createRoleSchema>
