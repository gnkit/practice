import { z } from 'zod'

export const createRoleSchema = z.object({
  name: z
    .string()
    .trim()
    .min(2, 'Минимум 2 символа')
    .max(60, 'Не больше 60 символов')
    .regex(
      /^[\p{L}\p{N}][\p{L}\p{N} _-]*$/u,
      'Буквы, цифры, пробел, дефис или подчёркивание',
    ),
})

export type CreateRoleValues = z.infer<typeof createRoleSchema>
