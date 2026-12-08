import { z } from 'zod'
import i18n from '@/i18n'

const optionalText = z
  .string()
  .trim()
  .max(255)
  .optional()
  .transform((value) => (value === '' ? undefined : value))

const error = (key: string) => ({ error: () => i18n.t(key) })

export const practiceTypeSchema = z.object({
  name_ru: z.string().trim().min(1, error('orders.validation.required')).max(255),
  name_kk: optionalText,
  name_en: optionalText,
})

export const institutionSchema = z.object({
  name: z.string().trim().min(1, error('orders.validation.required')).max(255),
  bin: z
    .string()
    .trim()
    .regex(/^$|^\d{12}$/, error('orders.validation.binDigits'))
    .optional(),
  region: optionalText,
  address: optionalText,
})

export const orderSchema = z.object({
  number: z.string().trim().min(1, error('orders.validation.required')).max(64),
})

export const assignmentSchema = z
  .object({
    order_id: z.string().min(1, error('orders.validation.chooseOrder')),
    student_id: z.string().min(1, error('orders.validation.chooseStudent')),
    institution_id: z.string().min(1, error('orders.validation.chooseInstitution')),
    tutor_id: z.string().min(1, error('orders.validation.chooseTutor')),
    starts_on: z.string().min(1, error('orders.validation.choosePeriod')),
    ends_on: z.string().min(1, error('orders.validation.choosePeriod')),
  })
  .refine((values) => values.ends_on >= values.starts_on, {
    path: ['ends_on'],
    error: () => i18n.t('orders.validation.endBeforeStart'),
  })

export type AssignmentValues = z.infer<typeof assignmentSchema>

export const assignmentEditSchema = z.object({
  order_id: z.string().min(1, error('orders.validation.chooseOrder')),
  institution_id: z.string().min(1, error('orders.validation.chooseInstitution')),
  tutor_id: z.string().min(1, error('orders.validation.chooseTutor')),
})

export type AssignmentEditValues = z.infer<typeof assignmentEditSchema>
