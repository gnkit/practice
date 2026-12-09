import { describe, expect, it } from 'vitest'
import { localIsoDate } from '@/lib/dates'
import {
  assignmentSchema,
  bulkSubmissionSchema,
  gradeSchema,
  inviteReviewerSchema,
  regradeSchema,
  removeReviewerSchema,
  returnWeekSchema,
  reviewerAddSchema,
  schoolConfirmationSchema,
  submissionWindowSchema,
  tutorChangeSchema,
  weekCommentSchema,
} from './schemas'

const valid = {
  order_id: '1',
  student_id: '2',
  institution_id: '3',
  tutor_id: '4',
  starts_on: '2026-01-19',
  ends_on: '2026-02-01',
}

describe('assignmentSchema', () => {
  it('accepts a full assignment with a valid period', () => {
    expect(assignmentSchema.safeParse(valid).success).toBe(true)
  })

  it('requires both period bounds', () => {
    expect(assignmentSchema.safeParse({ ...valid, starts_on: '' }).success).toBe(false)
    expect(assignmentSchema.safeParse({ ...valid, ends_on: '' }).success).toBe(false)
  })

  it('rejects an end date before the start date', () => {
    const result = assignmentSchema.safeParse({ ...valid, ends_on: '2026-01-18' })

    expect(result.success).toBe(false)

    if (!result.success) {
      expect(result.error.issues[0]?.path).toEqual(['ends_on'])
    }
  })

  it('accepts an optional period selector value', () => {
    expect(assignmentSchema.safeParse({ ...valid, period_id: '7' }).success).toBe(true)
  })
})

describe('bulkSubmissionSchema', () => {
  const valid = { until: localIsoDate(7), confirmed: true }

  it('accepts a confirmed seven-day extension', () => {
    expect(bulkSubmissionSchema.safeParse(valid).success).toBe(true)
  })

  it('rejects an unconfirmed extension', () => {
    const result = bulkSubmissionSchema.safeParse({ ...valid, confirmed: false })

    expect(result.success).toBe(false)

    if (!result.success) {
      expect(result.error.issues[0]?.path).toEqual(['confirmed'])
    }
  })

  it('rejects a past or too-far deadline', () => {
    expect(bulkSubmissionSchema.safeParse({ ...valid, until: localIsoDate(-1) }).success).toBe(
      false,
    )
    expect(bulkSubmissionSchema.safeParse({ ...valid, until: localIsoDate(8) }).success).toBe(
      false,
    )
  })

  it('rejects an empty deadline', () => {
    expect(bulkSubmissionSchema.safeParse({ ...valid, until: '' }).success).toBe(false)
  })
})

describe('submissionWindowSchema', () => {
  const options = {
    min: localIsoDate(0),
    max: localIsoDate(7),
    current: null,
  }

  it('accepts a deadline inside the window', () => {
    expect(
      submissionWindowSchema(options).safeParse({ until: localIsoDate(7) }).success,
    ).toBe(true)
  })

  it('rejects a past, too-far or shrinking deadline', () => {
    const shrinking = { ...options, current: localIsoDate(7) }

    expect(
      submissionWindowSchema(options).safeParse({ until: localIsoDate(-1) }).success,
    ).toBe(false)
    expect(
      submissionWindowSchema(options).safeParse({ until: localIsoDate(8) }).success,
    ).toBe(false)
    expect(
      submissionWindowSchema(shrinking).safeParse({ until: localIsoDate(5) }).success,
    ).toBe(false)
  })
})

describe('comment schemas', () => {
  it('limits school and student comments to 500 characters', () => {
    expect(schoolConfirmationSchema.safeParse({ comment: 'a'.repeat(500) }).success).toBe(true)
    expect(schoolConfirmationSchema.safeParse({ comment: 'a'.repeat(501) }).success).toBe(false)
    expect(
      weekCommentSchema.safeParse({ student_comment: 'a'.repeat(500) }).success,
    ).toBe(true)
    expect(
      weekCommentSchema.safeParse({ student_comment: 'a'.repeat(501) }).success,
    ).toBe(false)
  })

  it('requires a meaningful return comment and a deadline', () => {
    const schema = returnWeekSchema(localIsoDate(7))

    expect(
      schema.safeParse({
        reviewer_comment: '   ',
        until: localIsoDate(7),
      }).success,
    ).toBe(false)
    expect(
      schema.safeParse({
        reviewer_comment: 'Fix the report',
        until: '',
      }).success,
    ).toBe(false)
    expect(
      schema.safeParse({
        reviewer_comment: 'Fix the report',
        until: localIsoDate(8),
      }).success,
    ).toBe(false)
    expect(
      schema.safeParse({
        reviewer_comment: 'Fix the report',
        until: localIsoDate(7),
      }).success,
    ).toBe(true)
  })
})

describe('reviewer composition schemas', () => {
  it('requires only the user before publication', () => {
    expect(
      reviewerAddSchema(false).safeParse({
        user_id: '2',
        reason: '',
        confirm: false,
      }).success,
    ).toBe(true)
    expect(
      reviewerAddSchema(false).safeParse({
        user_id: '',
        reason: '',
        confirm: false,
      }).success,
    ).toBe(false)
  })

  it('requires a reason and confirmation after publication', () => {
    const schema = reviewerAddSchema(true)

    expect(
      schema.safeParse({ user_id: '2', reason: '', confirm: false }).success,
    ).toBe(false)
    expect(
      schema.safeParse({
        user_id: '2',
        reason: 'Позднее добавление',
        confirm: false,
      }).success,
    ).toBe(false)
    expect(
      schema.safeParse({
        user_id: '2',
        reason: 'Позднее добавление',
        confirm: true,
      }).success,
    ).toBe(true)
  })

  it('applies the same rule to the tutor and removal forms', () => {
    expect(
      tutorChangeSchema(true).safeParse({
        tutor_id: '3',
        reason: 'Смена руководителя',
        confirm: true,
      }).success,
    ).toBe(true)
    expect(
      tutorChangeSchema(true).safeParse({
        tutor_id: '3',
        reason: '',
        confirm: true,
      }).success,
    ).toBe(false)
    expect(
      removeReviewerSchema(true).safeParse({ reason: '', confirm: true }).success,
    ).toBe(false)
    expect(
      removeReviewerSchema(false).safeParse({ reason: '', confirm: false }).success,
    ).toBe(true)
  })
})

describe('inviteReviewerSchema', () => {
  it('requires twelve IIN digits and validates an optional email', () => {
    expect(
      inviteReviewerSchema.safeParse({
        iin: '990000000007',
        email: '',
      }).success,
    ).toBe(true)
    expect(
      inviteReviewerSchema.safeParse({
        iin: '99000000000',
      }).success,
    ).toBe(false)
    expect(
      inviteReviewerSchema.safeParse({
        iin: '990000000007',
        email: 'not-an-email',
      }).success,
    ).toBe(false)
  })
})

describe('grade schemas', () => {
  it('accepts an empty grade and the 0..100 boundary', () => {
    expect(gradeSchema.safeParse({ grade: '' }).success).toBe(true)
    expect(gradeSchema.safeParse({ grade: '0' }).success).toBe(true)
    expect(gradeSchema.safeParse({ grade: '100' }).success).toBe(true)
  })

  it('rejects a grade outside 0..100 or a fraction', () => {
    expect(gradeSchema.safeParse({ grade: '-1' }).success).toBe(false)
    expect(gradeSchema.safeParse({ grade: '101' }).success).toBe(false)
    expect(gradeSchema.safeParse({ grade: '1.5' }).success).toBe(false)
  })

  it('requires a regrade grade and a five-character reason', () => {
    expect(regradeSchema.safeParse({ grade: '90', reason: 'Апелляция' }).success).toBe(
      true,
    )
    expect(regradeSchema.safeParse({ grade: '', reason: 'Апелляция' }).success).toBe(
      false,
    )
    expect(regradeSchema.safeParse({ grade: '90', reason: 'ok' }).success).toBe(false)
  })
})
