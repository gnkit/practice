import { z } from 'zod'
import i18n from '@/i18n'

const optionalText = z
  .string()
  .trim()
  .max(255, { error: () => i18n.t('reference.validation.max255') })
  .optional()
  .transform((value) => (value === '' ? undefined : value))

const requiredText = z
  .string()
  .trim()
  .min(1, { error: () => i18n.t('reference.validation.required') })
  .max(255, { error: () => i18n.t('reference.validation.max255') })

const requiredCode = z
  .string()
  .trim()
  .min(1, { error: () => i18n.t('reference.validation.required') })
  .max(32, { error: () => i18n.t('reference.validation.max32') })

const parentId = z.coerce
  .number()
  .int({ error: () => i18n.t('reference.validation.chooseValue') })
  .positive({ error: () => i18n.t('reference.validation.chooseValue') })

export const facultySchema = z.object({
  name_ru: requiredText,
  name_kk: optionalText,
  name_en: optionalText,
})

export const departmentSchema = z.object({
  faculty_id: parentId,
  name_ru: requiredText,
  name_kk: optionalText,
  name_en: optionalText,
})

export const programSchema = z.object({
  department_id: parentId,
  program_group_id: z.union([z.literal(''), parentId]).optional(),
  code: requiredCode,
  name_ru: requiredText,
  name_kk: optionalText,
  name_en: optionalText,
  level: z.enum(['bachelor', 'master', 'phd']).optional(),
})

export const programGroupSchema = z.object({
  code: requiredCode,
  name_ru: requiredText,
  name_kk: optionalText,
  name_en: optionalText,
  department_id: z.union([z.literal(''), parentId]).optional(),
})

export const groupSchema = z.object({
  program_id: parentId,
  code: requiredCode,
  name_ru: requiredText,
  name_kk: optionalText,
  name_en: optionalText,
  course: z.coerce
    .number()
    .int()
    .min(1, { error: () => i18n.t('reference.validation.courseRange') })
    .max(6, { error: () => i18n.t('reference.validation.courseRange') }),
  language: z.enum(['kk', 'ru', 'en']),
})

export function programsLevels() {
  return [
    { value: 'bachelor', label: i18n.t('reference.levels.bachelor') },
    { value: 'master', label: i18n.t('reference.levels.master') },
    { value: 'phd', label: i18n.t('reference.levels.phd') },
  ]
}

export function groupLanguages() {
  return [
    { value: 'kk', label: i18n.t('reference.languages.kk') },
    { value: 'ru', label: i18n.t('reference.languages.ru') },
    { value: 'en', label: i18n.t('reference.languages.en') },
  ]
}

export function courseOptions() {
  return [1, 2, 3, 4, 5, 6].map((course) => ({
    value: String(course),
    label: i18n.t('reference.courseOption', { course }),
  }))
}
