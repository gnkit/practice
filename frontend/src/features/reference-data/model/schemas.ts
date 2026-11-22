import { z } from 'zod'

const optionalText = z
  .string()
  .trim()
  .max(255, 'Не больше 255 символов')
  .optional()
  .transform((value) => (value === '' ? undefined : value))

const requiredText = z.string().trim().min(1, 'Обязательное поле').max(255, 'Не больше 255 символов')

const requiredCode = z.string().trim().min(1, 'Обязательное поле').max(32, 'Не больше 32 символов')

const parentId = z.coerce.number().int('Выберите значение').positive('Выберите значение')

export const facultySchema = z.object({
  name_ru: requiredText,
  name_kz: optionalText,
  name_en: optionalText,
})

export const departmentSchema = z.object({
  faculty_id: parentId,
  name_ru: requiredText,
  name_kz: optionalText,
  name_en: optionalText,
})

export const programSchema = z.object({
  department_id: parentId,
  code: requiredCode,
  name_ru: requiredText,
  name_kz: optionalText,
  name_en: optionalText,
  level: z.enum(['bachelor', 'master', 'phd']).optional(),
})

export const groupSchema = z.object({
  program_id: parentId,
  code: requiredCode,
  name_ru: requiredText,
  name_kz: optionalText,
  name_en: optionalText,
  course: z.coerce.number().int().min(1, 'От 1 до 6').max(6, 'От 1 до 6'),
  language: z.enum(['kz', 'ru', 'en']),
})

export const programsLevels = [
  { value: 'bachelor', label: 'Бакалавриат' },
  { value: 'master', label: 'Магистратура' },
  { value: 'phd', label: 'PhD' },
]

export const groupLanguages = [
  { value: 'kz', label: 'Казахский' },
  { value: 'ru', label: 'Русский' },
  { value: 'en', label: 'Английский' },
]

export const courseOptions = [1, 2, 3, 4, 5, 6].map((course) => ({
  value: String(course),
  label: `${course} курс`,
}))
