import { z } from 'zod'

const optionalText = z
  .string()
  .trim()
  .max(255)
  .optional()
  .transform((value) => (value === '' ? undefined : value))

export const practiceTypeSchema = z.object({
  code: z.string().trim().min(1, 'Обязательное поле').max(32, 'Не больше 32 символов'),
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
  order_date: z.string().min(1, 'Укажите дату'),
  faculty_id: z.string().optional(),
  default_starts_on: z.string().optional(),
  default_ends_on: z.string().optional(),
})

export const assignmentSchema = z.object({
  order_id: z.string().min(1, 'Выберите приказ'),
  student_id: z.string().min(1, 'Выберите студента'),
  practice_type_id: z.string().min(1, 'Выберите тип практики'),
  institution_id: z.string().optional(),
  group_id: z.string().optional(),
  course: z.string().min(1, 'Выберите курс'),
  language: z.enum(['kz', 'ru', 'en']),
  starts_on: z.string().min(1, 'Укажите дату'),
  ends_on: z.string().min(1, 'Укажите дату'),
  submission_deadline: z.string().optional(),
  place_name: z.string().trim().min(1, 'Обязательное поле').max(255),
  section_label: z.string().trim().max(32).optional(),
  note: z.string().trim().max(2000).optional(),
})

export const courseOptions = [1, 2, 3, 4, 5, 6].map((course) => ({
  value: String(course),
  label: `${course} курс`,
}))
