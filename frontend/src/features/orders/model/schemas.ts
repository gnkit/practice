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

export const institutionSchema = z
  .object({
    name: z.string().trim().min(1, error('orders.validation.required')).max(255),
    bin: z
      .string()
      .trim()
      .regex(/^$|^\d{12}$/, error('orders.validation.binDigits'))
      .optional(),
    region: optionalText,
    address: optionalText,
    contract_number: optionalText,
    contract_starts_on: optionalText,
    contract_ends_on: optionalText,
    quota: z
      .string()
      .trim()
      .regex(/^$|^\d+$/, error('orders.validation.quotaDigits'))
      .optional(),
  })
  .refine(
    (value) =>
      !value.contract_starts_on ||
      !value.contract_ends_on ||
      value.contract_ends_on >= value.contract_starts_on,
    { path: ['contract_ends_on'], message: i18n.t('orders.validation.endBeforeStart') },
  )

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
  return z
    .object({ until: z.string().min(1, error('orders.validation.submissionUntilRequired')) })
    .superRefine((values, ctx) => {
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
    })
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

function addPublishedCompositionIssues(
  values: { reason: string; confirm: boolean },
  ctx: z.RefinementCtx,
  published: boolean,
): void {
  if (!published) {
    return
  }

  if (values.reason.trim().length < 5) {
    ctx.addIssue({
      code: 'custom',
      path: ['reason'],
      message: i18n.t('orders.diary.compositionReasonMin'),
    })
  }

  if (!values.confirm) {
    ctx.addIssue({
      code: 'custom',
      path: ['confirm'],
      message: i18n.t('orders.diary.compositionConfirmRequired'),
    })
  }
}

export function reviewerAddSchema(published: boolean) {
  return z
    .object({
      user_id: z.string().min(1, error('orders.validation.chooseUser')),
      reason: z.string().max(500, error('orders.validation.commentMax')),
      confirm: z.boolean(),
    })
    .superRefine((values, ctx) => addPublishedCompositionIssues(values, ctx, published))
}

export type ReviewerAddValues = z.infer<ReturnType<typeof reviewerAddSchema>>

export function tutorChangeSchema(published: boolean) {
  return z
    .object({
      tutor_id: z.string().min(1, error('orders.validation.chooseTutor')),
      reason: z.string().max(500, error('orders.validation.commentMax')),
      confirm: z.boolean(),
    })
    .superRefine((values, ctx) => addPublishedCompositionIssues(values, ctx, published))
}

export type TutorChangeValues = z.infer<ReturnType<typeof tutorChangeSchema>>

export function removeReviewerSchema(published: boolean) {
  return z
    .object({
      reason: z.string().max(500, error('orders.validation.commentMax')),
      confirm: z.boolean(),
    })
    .superRefine((values, ctx) => addPublishedCompositionIssues(values, ctx, published))
}

export type RemoveReviewerValues = z.infer<ReturnType<typeof removeReviewerSchema>>

export const inviteReviewerSchema = z.object({
  iin: z.string().regex(/^\d{12}$/, { error: () => i18n.t('users.validation.iinDigits') }),
  last_name: z.string().max(255, error('orders.validation.maxLength')).optional(),
  first_name: z.string().max(255, error('orders.validation.maxLength')).optional(),
  middle_name: z.string().max(255, error('orders.validation.maxLength')).optional(),
  email: z
    .union([z.literal(''), z.email({ error: () => i18n.t('users.validation.invalidEmail') })])
    .optional(),
})

export type InviteReviewerValues = z.infer<typeof inviteReviewerSchema>

export const gradeSchema = z.object({
  grade: z
    .string()
    .refine(
      (value) =>
        value === '' || (/^\d+$/.test(value) && Number(value) >= 0 && Number(value) <= 100),
      error('orders.validation.gradeRange'),
    ),
})

export type GradeValues = z.infer<typeof gradeSchema>

export const regradeSchema = z.object({
  grade: z
    .string()
    .refine(
      (value) => /^\d+$/.test(value) && Number(value) >= 0 && Number(value) <= 100,
      error('orders.validation.gradeRange'),
    ),
  reason: z
    .string()
    .max(500, error('orders.validation.commentMax'))
    .refine((value) => value.trim().length >= 5, error('orders.validation.regradeReasonMin')),
})

export type RegradeValues = z.infer<typeof regradeSchema>

export const approveOrderSchema = z.object({
  comment: z.string().trim().max(500, error('orders.validation.commentMax')),
})

export type ApproveOrderValues = z.infer<typeof approveOrderSchema>

export const returnOrderSchema = z.object({
  comment: z
    .string()
    .trim()
    .max(500, error('orders.validation.commentMax'))
    .refine((value) => value.length >= 5, error('orders.validation.approvalCommentMin')),
})

export type ReturnOrderValues = z.infer<typeof returnOrderSchema>

export const reopenOrderSchema = z.object({
  reason: z
    .string()
    .trim()
    .max(500, error('orders.validation.commentMax'))
    .refine((value) => value.length >= 5, error('orders.validation.approvalReasonMin')),
})

export type ReopenOrderValues = z.infer<typeof reopenOrderSchema>

export const signOrderSchema = z.object({
  number: z.string().trim().min(1, error('orders.validation.signNumberRequired')).max(64),
  registered_at: z.string().min(1, error('orders.validation.signDateRequired')),
})

export type SignOrderValues = z.infer<typeof signOrderSchema>

export const approvalRouteSchema = z
  .object({
    steps: z.array(
      z.object({
        role: z.string(),
        enabled: z.boolean(),
        user_id: z.string(),
      }),
    ),
  })
  .superRefine((values, ctx) => {
    if (!values.steps.some((step) => step.enabled)) {
      ctx.addIssue({
        code: 'custom',
        path: ['steps'],
        message: i18n.t('orders.validation.routeRequiresStep'),
      })
    }
  })

export type ApprovalRouteValues = z.infer<typeof approvalRouteSchema>
