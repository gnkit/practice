import { z } from 'zod'

export const createRoleSchema = z.object({
  name: z
    .string()
    .trim()
    .regex(/^[a-z][a-z_]{2,31}$/, 'Строчные латинские буквы и подчёркивания, 3–32 символа'),
  label: z.string().trim().min(1, 'Обязательное поле').max(120, 'Не больше 120 символов'),
})

export type CreateRoleValues = z.infer<typeof createRoleSchema>
