import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-error'
import type * as OrdersModule from '../model/useOrders'
import type { DiaryWeekItem } from '../api/ordersApi'
import { WeekFiles } from './DiaryPage'

const mocks = vi.hoisted(() => ({
  upload: vi.fn(),
  removeReport: vi.fn(),
  submit: vi.fn(),
  comment: vi.fn(),
  confirmWeek: vi.fn(),
  removeConfirmation: vi.fn(),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { id: 1, full_name: 'Студент' } }),
}))

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useUploadWeekReport: () => ({ mutateAsync: mocks.upload, isPending: false }),
    useDeleteWeekReport: () => ({ mutateAsync: mocks.removeReport, isPending: false }),
    useSubmitWeek: () => ({ mutateAsync: mocks.submit, isPending: false }),
    useUpdateWeekComment: () => ({ mutateAsync: mocks.comment, isPending: false }),
    useConfirmWeek: () => ({ mutateAsync: mocks.confirmWeek, isPending: false }),
    useRemoveWeekConfirmation: () => ({
      mutateAsync: mocks.removeConfirmation,
      isPending: false,
    }),
  }
})

function week(overrides: Partial<DiaryWeekItem> = {}): DiaryWeekItem {
  return {
    id: 5,
    number: 1,
    starts_on: '2026-01-05',
    ends_on: '2026-01-11',
    status: 'draft',
    student_comment: null,
    reviewer_comment: null,
    is_overdue: false,
    is_open_for_submission: true,
    submission_state: 'open',
    submission_open_until: null,
    can_review: false,
    can_return: false,
    can_open_submission: false,
    can_close_submission: false,
    confirmations: [],
    confirmed: false,
    can_confirm: false,
    can_remove_confirmation: false,
    report: {
      download_url: '/api/v1/diary-weeks/5/report/download',
      file_name: 'report.pdf',
    },
    ...overrides,
  }
}

describe('WeekFiles confirm dialog', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('deletes the report only after confirmation', async () => {
    mocks.removeReport.mockResolvedValue({})

    render(<WeekFiles week={week()} isStudentOwner canManage />)

    fireEvent.click(screen.getByRole('button', { name: 'Удалить отчёт' }))

    expect(mocks.removeReport).not.toHaveBeenCalled()
    expect(screen.getByRole('dialog')).toHaveTextContent('Удалить отчёт?')

    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Удалить' }))

    await waitFor(() => expect(mocks.removeReport).toHaveBeenCalledWith(5))
  })

  it('limits the student comment to 500 characters', () => {
    render(<WeekFiles week={week()} isStudentOwner canManage />)

    const comment = screen.getByLabelText('Комментарий студента')

    expect(comment).toHaveAttribute('maxlength', '500')
    expect(comment).toHaveAttribute(
      'placeholder',
      'Необязательно. Можно сохранить и без отчёта — после отправки недели блокируется.',
    )
  })

  it('saves the student comment through the form', async () => {
    mocks.comment.mockResolvedValue({})

    render(<WeekFiles week={week()} isStudentOwner canManage />)

    fireEvent.change(screen.getByLabelText('Комментарий студента'), {
      target: { value: 'Новый комментарий' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить комментарий' }))

    await waitFor(() =>
      expect(mocks.comment).toHaveBeenCalledWith({
        weekId: 5,
        comment: 'Новый комментарий',
      }),
    )
  })

  it('shows an API error inside the dialog and keeps it open', async () => {
    mocks.removeReport.mockRejectedValue(new ApiError('Файл уже удалён.', 409))

    render(<WeekFiles week={week()} isStudentOwner canManage />)

    fireEvent.click(screen.getByRole('button', { name: 'Удалить отчёт' }))
    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Удалить' }))

    await waitFor(() => expect(screen.getByRole('dialog')).toHaveTextContent('Файл уже удалён.'))
  })
})
