import { z } from 'zod'

export const iinSchema = z
  .string()
  .trim()
  .regex(/^\d{12}$/, 'ИИН состоит из 12 цифр')

export const newPasswordSchema = z
  .string()
  .min(10, 'Пароль должен содержать минимум 10 символов')

export const loginSchema = z.object({
  iin: iinSchema,
  password: z.string().min(1, 'Введите пароль'),
})

export const activationSchema = z
  .object({
    iin: iinSchema,
    code: z.string().trim().min(4, 'Введите код из сообщения'),
    password: newPasswordSchema,
    password_confirmation: z.string().min(1, 'Повторите пароль'),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ['password_confirmation'],
    message: 'Пароли не совпадают',
  })

export const changePasswordSchema = z
  .object({
    current_password: z.string().min(1, 'Введите текущий пароль'),
    password: newPasswordSchema,
    password_confirmation: z.string().min(1, 'Повторите пароль'),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ['password_confirmation'],
    message: 'Пароли не совпадают',
  })

export type LoginValues = z.infer<typeof loginSchema>
export type ActivationValues = z.infer<typeof activationSchema>
export type ChangePasswordValues = z.infer<typeof changePasswordSchema>
