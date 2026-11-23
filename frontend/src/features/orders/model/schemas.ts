import { z } from 'zod'

const optionalText = z
  .string()
  .trim()
  .max(255)
  .optional()
  .transform((value) => (value === '' ? undefined : value))

export const practiceTypeSchema = z.object({
  name_ru: z.string().trim().min(1, 'Обязательное поле').max(255),
  name_kz: optionalText,
  name_en: optionalText,
})

export const institutionSchema = z.object({
  name: z.string().trim().min(1, 'Обязательное поле').max(255),
  bin: z
    .string()
    .trim()
    .regex(/^$|^\d{12}$/, 'БИН состоит из 12 цифр')
    .optional(),
  region: optionalText,
  address: optionalText,
})

export const orderSchema = z.object({
  number: z.string().trim().min(1, 'Обязательное поле').max(64),
})

export const assignmentSchema = z.object({
  order_id: z.string().min(1, 'Выберите приказ'),
  student_id: z.string().min(1, 'Выберите студента'),
  institution_id: z.string().min(1, 'Выберите организацию'),
  tutor_id: z.string().min(1, 'Выберите тьютора'),
})

export type AssignmentValues = z.infer<typeof assignmentSchema>
