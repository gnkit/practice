import { z } from 'zod'
import i18n from '@/i18n'
import { localIsoDate } from '@/lib/dates'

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
    period_id: z.string().optional(),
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

export const bulkSubmissionSchema = z
  .object({
    until: z.string().min(1, error('orders.validation.submissionUntilRequired')),
    confirmed: z.boolean(),
  })
  .superRefine((values, ctx) => {
    if (values.until !== '') {
      if (values.until < localIsoDate(0)) {
        ctx.addIssue({
          code: 'custom',
          path: ['until'],
          message: i18n.t('orders.validation.submissionUntilPast'),
        })
      } else if (values.until > localIsoDate(7)) {
        ctx.addIssue({
          code: 'custom',
          path: ['until'],
          message: i18n.t('orders.validation.submissionUntilMax'),
        })
      }
    }

    if (!values.confirmed) {
      ctx.addIssue({
        code: 'custom',
        path: ['confirmed'],
        message: i18n.t('orders.diaryList.extendConfirmRequired'),
      })
    }
  })

export type BulkSubmissionValues = z.infer<typeof bulkSubmissionSchema>

export function submissionWindowSchema(options: {
  min: string
  max: string
  current: string | null
}) {
  return z.object({ until: z.string().min(1, error('orders.validation.submissionUntilRequired')) }).superRefine(
    (values, ctx) => {
      if (values.until === '') {
        return
      }

      if (values.until < options.min) {
        ctx.addIssue({
          code: 'custom',
          path: ['until'],
          message: i18n.t('orders.validation.submissionUntilPast'),
        })

        return
      }

      if (values.until > options.max) {
        ctx.addIssue({
          code: 'custom',
          path: ['until'],
          message: i18n.t('orders.validation.submissionUntilMax'),
        })

        return
      }

      if (options.current !== null && values.until < options.current) {
        ctx.addIssue({
          code: 'custom',
          path: ['until'],
          message: i18n.t('orders.validation.submissionUntilShrink'),
        })
      }
    },
  )
}

export type SubmissionWindowValues = { until: string }

export const schoolConfirmationSchema = z.object({
  comment: z.string().max(500, error('orders.validation.commentMax')),
})

export type SchoolConfirmationValues = z.infer<typeof schoolConfirmationSchema>

export const weekCommentSchema = z.object({
  student_comment: z.string().max(500, error('orders.validation.commentMax')),
})

export type WeekCommentValues = z.infer<typeof weekCommentSchema>

export function returnWeekSchema(max: string) {
  return z
    .object({
      reviewer_comment: z
        .string()
        .max(500, error('orders.validation.commentMax'))
        .refine((value) => value.trim().length >= 5, error('orders.validation.returnCommentMin')),
      until: z.string().min(1, error('orders.validation.returnUntilRequired')),
    })
    .superRefine((values, ctx) => {
      if (values.until !== '' && values.until > max) {
        ctx.addIssue({
          code: 'custom',
          path: ['until'],
          message: i18n.t('orders.validation.returnUntilMax'),
        })
      }
    })
}

export type ReturnWeekValues = { reviewer_comment: string; until: string }
