import { z } from 'zod'
import i18n from '@/i18n'

export const iinSchema = z
  .string()
  .trim()
  .regex(/^\d{12}$/, { error: () => i18n.t('auth.validation.iinDigits') })

export const newPasswordSchema = z
  .string()
  .min(10, { error: () => i18n.t('auth.validation.passwordMin') })

export const loginSchema = z.object({
  iin: iinSchema,
  password: z.string().min(1, { error: () => i18n.t('auth.validation.enterPassword') }),
})

export const activationSchema = z
  .object({
    iin: iinSchema,
    code: z
      .string()
      .trim()
      .min(4, { error: () => i18n.t('auth.validation.enterCode') }),
    password: newPasswordSchema,
    password_confirmation: z
      .string()
      .min(1, { error: () => i18n.t('auth.validation.repeatPassword') }),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ['password_confirmation'],
    error: () => i18n.t('auth.validation.passwordsMismatch'),
  })

export const changePasswordSchema = z
  .object({
    current_password: z
      .string()
      .min(1, { error: () => i18n.t('auth.validation.enterCurrentPassword') }),
    password: newPasswordSchema,
    password_confirmation: z
      .string()
      .min(1, { error: () => i18n.t('auth.validation.repeatPassword') }),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ['password_confirmation'],
    error: () => i18n.t('auth.validation.passwordsMismatch'),
  })

export type LoginValues = z.infer<typeof loginSchema>
export type ActivationValues = z.infer<typeof activationSchema>
export type ChangePasswordValues = z.infer<typeof changePasswordSchema>
