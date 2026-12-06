import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type * as OrdersModule from '../model/useOrders'
import type { DiaryWeekItem } from '../api/ordersApi'
import { OpenSubmissionControl } from './DiaryPage'

const mocks = vi.hoisted(() => ({
  open: vi.fn(),
  close: vi.fn(),
}))

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useOpenWeekSubmission: () => ({ mutateAsync: mocks.open, isPending: false }),
    useCloseWeekSubmission: () => ({ mutateAsync: mocks.close, isPending: false }),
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

describe('OpenSubmissionControl', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('requires a reason before opening the week', async () => {
    render(<OpenSubmissionControl week={week()} />)

    fireEvent.click(screen.getByRole('button', { name: 'Открыть сдачу' }))

    expect(
      screen.getByText('Укажите причину продления (минимум 5 символов).'),
    ).toBeInTheDocument()
    expect(mocks.open).not.toHaveBeenCalled()
  })

  it('rejects an empty or past deadline before calling the API', () => {
    render(<OpenSubmissionControl week={week()} />)

    fireEvent.change(screen.getByLabelText('Открыть сдачу до'), {
      target: { value: '2020-01-01' },
    })
    fireEvent.change(screen.getByLabelText('Причина продления'), {
      target: { value: 'Студент болел, продление по заявлению' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Открыть сдачу' }))

    expect(screen.getByText('Дата не может быть в прошлом.')).toBeInTheDocument()
    expect(mocks.open).not.toHaveBeenCalled()
  })

  it('sends the deadline and the reason', async () => {
    mocks.open.mockResolvedValue({})
    const until = isoInDays(7)

    render(<OpenSubmissionControl week={week()} />)

    fireEvent.change(screen.getByLabelText('Открыть сдачу до'), {
      target: { value: until },
    })
    fireEvent.change(screen.getByLabelText('Причина продления'), {
      target: { value: 'Студент болел, продление по заявлению' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Открыть сдачу' }))

    await waitFor(() =>
      expect(mocks.open).toHaveBeenCalledWith({
        weekId: 5,
        until,
        reason: 'Студент болел, продление по заявлению',
      }),
    )
  })

  it('extends an already open window by one more week', async () => {
    mocks.open.mockResolvedValue({})
    const current = isoInDays(3)
    const next = isoInDays(7)

    render(
      <OpenSubmissionControl
        week={week({
          submission_open_until: current,
          is_open_for_submission: true,
        })}
      />,
    )

    // Every extension is capped at one week from today.
    expect(screen.getByLabelText('Продлить сдачу до')).toHaveValue(next)
    expect(screen.getByLabelText('Продлить сдачу до')).toHaveAttribute('max', next)

    fireEvent.change(screen.getByLabelText('Продлить сдачу до'), {
      target: { value: next },
    })
    fireEvent.change(screen.getByLabelText('Причина продления'), {
      target: { value: 'Студент просит продлить срок' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Продлить сдачу' }))

    await waitFor(() =>
      expect(mocks.open).toHaveBeenCalledWith({
        weekId: 5,
        until: next,
        reason: 'Студент просит продлить срок',
      }),
    )
  })

  it('guides to close and open again when a legacy window exceeds the cap', () => {
    render(
      <OpenSubmissionControl
        week={week({
          submission_open_until: isoInDays(30),
          is_open_for_submission: true,
        })}
      />,
    )

    expect(screen.getByText(/Окно уже открыто до/)).toBeInTheDocument()
    expect(screen.queryByLabelText('Продлить сдачу до')).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Закрыть сдачу' })).toBeInTheDocument()
  })

  it('rejects a deadline earlier than the current extension', () => {
    const current = isoInDays(7)
    const earlier = isoInDays(5)

    render(
      <OpenSubmissionControl
        week={week({
          submission_open_until: current,
          is_open_for_submission: true,
        })}
      />,
    )

    fireEvent.change(screen.getByLabelText('Продлить сдачу до'), {
      target: { value: earlier },
    })
    fireEvent.change(screen.getByLabelText('Причина продления'), {
      target: { value: 'Студент просит продлить срок' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Продлить сдачу' }))

    expect(
      screen.getByText('Новый срок не может быть раньше текущего продления.'),
    ).toBeInTheDocument()
    expect(mocks.open).not.toHaveBeenCalled()
  })

  it('offers the extension form for an expired window instead of a dead end', () => {
    render(
      <OpenSubmissionControl
        week={week({
          submission_open_until: '2026-01-09',
          is_open_for_submission: false,
          submission_state: 'closed',
        })}
      />,
    )

    expect(
      screen.getByText('Продление истекло: было до 09.01.2026'),
    ).toBeInTheDocument()
    expect(screen.getByLabelText('Продлить сдачу до')).toBeInTheDocument()
    expect(screen.getByLabelText('Причина продления')).toBeInTheDocument()
  })

  it('closes the window when the server allows it', async () => {
    mocks.close.mockResolvedValue({})

    render(
      <OpenSubmissionControl
        week={week({
          submission_open_until: isoInDays(5),
          is_open_for_submission: true,
        })}
      />,
    )

    fireEvent.click(screen.getByRole('button', { name: 'Закрыть сдачу' }))

    await waitFor(() => expect(mocks.close).toHaveBeenCalledWith(5))
  })

  it('hides the close button without the close permission', () => {
    render(
      <OpenSubmissionControl
        week={{
          ...week({
            submission_open_until: isoInDays(5),
            is_open_for_submission: true,
          }),
          can_close_submission: false,
        }}
      />,
    )

    expect(screen.queryByRole('button', { name: 'Закрыть сдачу' })).not.toBeInTheDocument()
  })

  it('renders no form when the server forbids opening', () => {
    render(<OpenSubmissionControl week={week({ can_open_submission: false })} />)

    expect(screen.queryByLabelText('Открыть сдачу до')).not.toBeInTheDocument()
    expect(screen.queryByLabelText('Причина продления')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Открыть сдачу' })).not.toBeInTheDocument()
  })
})
