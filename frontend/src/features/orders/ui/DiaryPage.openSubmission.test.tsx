import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type * as OrdersModule from '../model/useOrders'
import type { DiaryWeekItem } from '../api/ordersApi'
import { SubmissionWindowCell, SubmissionWindowForm } from './DiaryPage'

const mocks = vi.hoisted(() => ({
  open: vi.fn(),
}))

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useOpenWeekSubmission: () => ({ mutateAsync: mocks.open, isPending: false }),
  }
})

function isoInDays(days: number): string {
  const date = new Date()
  date.setDate(date.getDate() + days)

  const pad = (value: number) => String(value).padStart(2, '0')

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function week(overrides: Partial<DiaryWeekItem> = {}): DiaryWeekItem {
  return {
    id: 5,
    number: 1,
    starts_on: '2026-01-05',
    ends_on: '2026-01-11',
    status: 'draft',
    student_comment: null,
    reviewer_comment: null,
    is_overdue: true,
    is_open_for_submission: false,
    submission_state: 'closed',
    submission_open_until: null,
    can_review: false,
    can_return: false,
    can_open_submission: true,
    can_close_submission: true,
    school_confirmations: [],
    school_confirmed: false,
    can_confirm_school: false,
    can_remove_school_confirmation: false,
    report: null,
    ...overrides,
  }
}

describe('SubmissionWindowForm', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('opens the window with the deadline only', async () => {
    mocks.open.mockResolvedValue({})
    const until = isoInDays(7)

    render(<SubmissionWindowForm week={week()} onDone={vi.fn()} />)

    fireEvent.change(screen.getByLabelText('Открыть сдачу до'), {
      target: { value: until },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Открыть сдачу' }))

    await waitFor(() =>
      expect(mocks.open).toHaveBeenCalledWith({ weekId: 5, until }),
    )
  })

  it('rejects a past deadline before calling the API', () => {
    render(<SubmissionWindowForm week={week()} onDone={vi.fn()} />)

    fireEvent.change(screen.getByLabelText('Открыть сдачу до'), {
      target: { value: '2020-01-01' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Открыть сдачу' }))

    expect(screen.getByText('Дата не может быть в прошлом.')).toBeInTheDocument()
    expect(mocks.open).not.toHaveBeenCalled()
  })

  it('requires a deadline', () => {
    render(<SubmissionWindowForm week={week()} onDone={vi.fn()} />)

    fireEvent.change(screen.getByLabelText('Открыть сдачу до'), {
      target: { value: '' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Открыть сдачу' }))

    expect(screen.getByText('Укажите дату продления.')).toBeInTheDocument()
    expect(mocks.open).not.toHaveBeenCalled()
  })

  it('extends an expired window', async () => {
    mocks.open.mockResolvedValue({})
    const expired = isoInDays(-2)
    const next = isoInDays(7)

    render(
      <SubmissionWindowForm
        week={week({
          submission_open_until: expired,
          is_open_for_submission: false,
          submission_until_max: next,
        })}
        onDone={vi.fn()}
      />,
    )

    expect(screen.getByLabelText('Продлить сдачу до')).toHaveValue(next)
    fireEvent.click(screen.getByRole('button', { name: 'Продлить сдачу' }))

    await waitFor(() =>
      expect(mocks.open).toHaveBeenCalledWith({ weekId: 5, until: next }),
    )
  })

  it('extends an already open window', async () => {
    mocks.open.mockResolvedValue({})
    const current = isoInDays(3)
    const next = isoInDays(7)

    render(
      <SubmissionWindowForm
        week={week({
          submission_open_until: current,
          is_open_for_submission: true,
        })}
        onDone={vi.fn()}
      />,
    )

    expect(screen.getByLabelText('Продлить сдачу до')).toHaveValue(next)
    expect(screen.getByLabelText('Продлить сдачу до')).toHaveAttribute('max', next)

    fireEvent.click(screen.getByRole('button', { name: 'Продлить сдачу' }))

    await waitFor(() =>
      expect(mocks.open).toHaveBeenCalledWith({ weekId: 5, until: next }),
    )
  })

  it('rejects a deadline earlier than the current extension', () => {
    const current = isoInDays(7)
    const earlier = isoInDays(5)

    render(
      <SubmissionWindowForm
        week={week({
          submission_open_until: current,
          is_open_for_submission: true,
        })}
        onDone={vi.fn()}
      />,
    )

    fireEvent.change(screen.getByLabelText('Продлить сдачу до'), {
      target: { value: earlier },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Продлить сдачу' }))

    expect(
      screen.getByText('Новый срок не может быть раньше текущего продления.'),
    ).toBeInTheDocument()
    expect(mocks.open).not.toHaveBeenCalled()
  })
})

describe('SubmissionWindowCell', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('shows open/extend and close actions inline', () => {
    const onOpen = vi.fn()

    render(
      <SubmissionWindowCell
        week={week({
          submission_open_until: isoInDays(5),
          is_open_for_submission: true,
        })}
        onOpen={onOpen}
        onClose={vi.fn()}
      />,
    )

    fireEvent.click(screen.getByRole('button', { name: 'Продлить сдачу' }))

    expect(onOpen).toHaveBeenCalled()
    expect(screen.getByRole('button', { name: 'Закрыть сдачу' })).toBeInTheDocument()
  })

  it('calls onClose without asking for a reason', () => {
    const onClose = vi.fn()

    render(
      <SubmissionWindowCell
        week={week({
          submission_open_until: isoInDays(5),
          is_open_for_submission: true,
        })}
        onOpen={vi.fn()}
        onClose={onClose}
      />,
    )

    fireEvent.click(screen.getByRole('button', { name: 'Закрыть сдачу' }))

    expect(onClose).toHaveBeenCalled()
  })

  it('shows no actions without the open and close permissions', () => {
    render(
      <SubmissionWindowCell
        week={week({
          submission_open_until: isoInDays(5),
          is_open_for_submission: true,
          can_open_submission: false,
          can_close_submission: false,
        })}
        onOpen={vi.fn()}
        onClose={vi.fn()}
      />,
    )

    expect(screen.queryByRole('button', { name: 'Продлить сдачу' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Закрыть сдачу' })).not.toBeInTheDocument()
  })

  it('disables the actions while a window request is pending', () => {
    render(
      <SubmissionWindowCell
        week={week({
          submission_open_until: isoInDays(5),
          is_open_for_submission: true,
        })}
        busy
        onOpen={vi.fn()}
        onClose={vi.fn()}
      />,
    )

    expect(screen.getByRole('button', { name: 'Продлить сдачу' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Закрыть сдачу' })).toBeDisabled()
  })

  it('does not offer an impossible extension beyond the cap', () => {
    render(
      <SubmissionWindowCell
        week={week({
          submission_open_until: isoInDays(30),
          is_open_for_submission: true,
        })}
        onOpen={vi.fn()}
        onClose={vi.fn()}
      />,
    )

    expect(screen.getByText(/Окно уже открыто до/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Продлить сдачу' })).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Закрыть сдачу' })).toBeInTheDocument()
  })
})
