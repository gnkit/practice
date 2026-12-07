import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type * as OrdersModule from '../model/useOrders'
import type { DiaryItem, DiaryWeekItem } from '../api/ordersApi'
import { DiaryPeriodCorrectionDialog } from './DiaryPeriodCorrectionDialog'

const mocks = vi.hoisted(() => ({
  correct: vi.fn(),
}))

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useCorrectDiaryPeriod: () => ({ mutateAsync: mocks.correct, isPending: false }),
  }
})

function week(overrides: Partial<DiaryWeekItem> = {}): DiaryWeekItem {
  return {
    id: 10,
    number: 1,
    starts_on: '2026-09-08',
    ends_on: '2026-09-14',
    status: 'submitted',
    student_comment: null,
    reviewer_comment: null,
    is_overdue: false,
    is_open_for_submission: false,
    submission_state: 'closed',
    submission_open_until: null,
    can_review: false,
    can_return: false,
    can_open_submission: false,
    can_close_submission: false,
    school_confirmations: [],
    school_confirmed: false,
    can_confirm_school: false,
    can_remove_school_confirmation: false,
    report: null,
    ...overrides,
  }
}

function diary(): DiaryItem {
  return {
    id: 7,
    starts_on: '2026-09-08',
    ends_on: '2026-09-21',
    final_grade: null,
    final_grade_pending: false,
    pending_reviewers: [],
    status: 'submitted',
    weeks: [
      week(),
      week({
        id: 11,
        number: 2,
        starts_on: '2026-09-15',
        ends_on: '2026-09-21',
        status: 'draft',
      }),
    ],
    reviewers: [],
    school_characteristic_file: null,
    can_manage_school_characteristic: true,
    all_weeks_checked: false,
    is_period_locked: true,
    can_manage: true,
    can_extend_submission: false,
    can_correct_period: true,
    can_manage_reviewers: false,
    can_correct_reviewers: false,
    can_change_tutor: false,
    can_invite_reviewer: false,
    can_publish: false,
    publish_blockers: [],
    created_at: null,
  }
}

describe('DiaryPeriodCorrectionDialog', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('warns about affected weeks and sends every week with reason and confirm', async () => {
    mocks.correct.mockResolvedValue({})

    render(<DiaryPeriodCorrectionDialog diary={diary()} />)

    fireEvent.click(screen.getByRole('button', { name: 'Корректировать период' }))

    expect(screen.getByText(/Затронуты недели с данными: 1/)).toBeInTheDocument()

    fireEvent.change(screen.getByLabelText('Начало недели 1'), {
      target: { value: '2026-09-09' },
    })
    fireEvent.change(screen.getByLabelText('Конец недели 1'), {
      target: { value: '2026-09-15' },
    })
    fireEvent.change(screen.getByLabelText('Начало недели 2'), {
      target: { value: '2026-09-16' },
    })
    fireEvent.change(screen.getByLabelText('Конец недели 2'), {
      target: { value: '2026-09-22' },
    })
    fireEvent.change(screen.getByLabelText('Причина'), {
      target: { value: 'Ошибка в датах приказа' },
    })
    fireEvent.click(screen.getByRole('checkbox', { name: /Подтверждаю/ }))
    fireEvent.click(screen.getByRole('button', { name: /^Корректировать$/ }))

    await waitFor(() =>
      expect(mocks.correct).toHaveBeenCalledWith({
        id: 7,
        payload: {
          weeks: [
            { id: 10, starts_on: '2026-09-09', ends_on: '2026-09-15' },
            { id: 11, starts_on: '2026-09-16', ends_on: '2026-09-22' },
          ],
          reason: 'Ошибка в датах приказа',
          confirm: true,
        },
      }),
    )
  })

  it('blocks a gap between weeks before calling the server', async () => {
    render(<DiaryPeriodCorrectionDialog diary={diary()} />)

    fireEvent.click(screen.getByRole('button', { name: 'Корректировать период' }))
    fireEvent.change(screen.getByLabelText('Начало недели 2'), {
      target: { value: '2026-09-17' },
    })
    fireEvent.change(screen.getByLabelText('Причина'), {
      target: { value: 'Ошибка в датах приказа' },
    })
    fireEvent.click(screen.getByRole('checkbox', { name: /Подтверждаю/ }))
    fireEvent.click(screen.getByRole('button', { name: /^Корректировать$/ }))

    expect(
      await screen.findByText('Недели должны идти подряд без пропусков и пересечений.'),
    ).toBeInTheDocument()
    expect(mocks.correct).not.toHaveBeenCalled()
  })
})
