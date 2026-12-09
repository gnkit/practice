import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { formatIsoDate } from '@/lib/dates'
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

function navigateToMonth(iso: string) {
  const targetMonth = iso.slice(0, 7)

  for (let attempt = 0; attempt < 24; attempt += 1) {
    const current = document
      .querySelector('[data-calendar-month]')
      ?.getAttribute('data-calendar-month')

    if (current === undefined || current === null || current === targetMonth) {
      return
    }

    fireEvent.click(
      screen.getByRole('button', {
        name: current < targetMonth ? 'Следующий месяц' : 'Предыдущий месяц',
      }),
    )
  }
}

function pickDay(label: string, iso: string) {
  fireEvent.click(screen.getByLabelText(label))
  navigateToMonth(iso)
  fireEvent.click(document.querySelector(`[data-date="${iso}"]`)!)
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

    expect(screen.getByLabelText('Открыть сдачу до')).toHaveTextContent(
      formatIsoDate(until),
    )
    fireEvent.click(screen.getByRole('button', { name: 'Открыть сдачу' }))

    await waitFor(() =>
      expect(mocks.open).toHaveBeenCalledWith({ weekId: 5, until }),
    )
  })

  it('disables a past day before calling the API', () => {
    const past = isoInDays(-1)

    render(<SubmissionWindowForm week={week()} onDone={vi.fn()} />)

    fireEvent.click(screen.getByLabelText('Открыть сдачу до'))
    navigateToMonth(past)

    expect(document.querySelector(`[data-date="${past}"]`)).toBeDisabled()
    expect(mocks.open).not.toHaveBeenCalled()
  })

  it('does not render a clear action for a required deadline', () => {
    render(<SubmissionWindowForm week={week()} onDone={vi.fn()} />)

    expect(
      screen.queryByRole('button', { name: 'Очистить дату' }),
    ).not.toBeInTheDocument()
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

    expect(screen.getByLabelText('Продлить сдачу до')).toHaveTextContent(
      formatIsoDate(next),
    )
    fireEvent.click(screen.getByRole('button', { name: 'Продлить сдачу' }))

    await waitFor(() =>
      expect(mocks.open).toHaveBeenCalledWith({ weekId: 5, until: next }),
    )
  })

  it('extends an already open window', async () => {
    mocks.open.mockResolvedValue({})
    const current = isoInDays(3)
    const next = isoInDays(7)
    const beyond = isoInDays(8)

    render(
      <SubmissionWindowForm
        week={week({
          submission_open_until: current,
          is_open_for_submission: true,
        })}
        onDone={vi.fn()}
      />,
    )

    expect(screen.getByLabelText('Продлить сдачу до')).toHaveTextContent(
      formatIsoDate(next),
    )

    fireEvent.click(screen.getByLabelText('Продлить сдачу до'))
    navigateToMonth(beyond)
    expect(document.querySelector(`[data-date="${beyond}"]`)).toBeDisabled()
    fireEvent.click(screen.getByLabelText('Продлить сдачу до'))

    fireEvent.click(screen.getByRole('button', { name: 'Продлить сдачу' }))

    await waitFor(() =>
      expect(mocks.open).toHaveBeenCalledWith({ weekId: 5, until: next }),
    )
  })

  it('rejects a deadline earlier than the current extension', async () => {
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

    pickDay('Продлить сдачу до', earlier)
    fireEvent.click(screen.getByRole('button', { name: 'Продлить сдачу' }))

    expect(
      await screen.findByText('Новый срок не может быть раньше текущего продления.'),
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
