import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-error'
import type * as OrdersModule from '../model/useOrders'
import type { DiaryItem, DiaryWeekItem } from '../api/ordersApi'
import { DiaryWeeksSection } from './DiaryPage'

const mocks = vi.hoisted(() => ({
  correct: vi.fn(),
  correctPending: false,
  open: vi.fn(),
  close: vi.fn(),
  confirmSchool: vi.fn(),
  removeSchool: vi.fn(),
  check: vi.fn(),
  returnWeek: vi.fn(),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { id: 1, full_name: 'Представитель школы' } }),
}))

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useCorrectDiaryPeriod: () => ({
      mutateAsync: mocks.correct,
      isPending: mocks.correctPending,
    }),
    useOpenWeekSubmission: () => ({ mutateAsync: mocks.open, isPending: false }),
    useCloseWeekSubmission: () => ({ mutateAsync: mocks.close, isPending: false }),
    useConfirmSchoolWeek: () => ({ mutateAsync: mocks.confirmSchool, isPending: false }),
    useRemoveSchoolConfirmation: () => ({
      mutateAsync: mocks.removeSchool,
      isPending: false,
    }),
    useCheckWeek: () => ({ mutateAsync: mocks.check, isPending: false }),
    useReturnWeek: () => ({ mutateAsync: mocks.returnWeek, isPending: false }),
  }
})

function week(overrides: Partial<DiaryWeekItem> = {}): DiaryWeekItem {
  return {
    id: 10,
    number: 1,
    starts_on: '2026-09-08',
    ends_on: '2026-09-14',
    status: 'draft',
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
    pending_reviewers_count: 0,
    status: 'in_progress',
    weeks: [
      week(),
      week({
        id: 11,
        number: 2,
        starts_on: '2026-09-15',
        ends_on: '2026-09-21',
      }),
    ],
    reviewers: [],
    school_characteristic_file: null,
    can_manage_school_characteristic: false,
    all_weeks_checked: false,
    is_period_locked: true,
    can_manage: true,
    can_update_dates: true,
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

function renderSection(item: DiaryItem = diary()) {
  const client = new QueryClient({ defaultOptions: { mutations: { retry: false } } })
  const view = (
    <QueryClientProvider client={client}>
      <DiaryWeeksSection diary={item} isStudentOwner={false} />
    </QueryClientProvider>
  )

  return { client, tree: view, ...render(view) }
}

function pickDay(label: string, iso: string) {
  fireEvent.click(screen.getByLabelText(label))
  fireEvent.click(document.querySelector(`[data-date="${iso}"]`)!)
}

describe('DiaryWeeksSection', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.correctPending = false
    mocks.correct.mockResolvedValue(diary())
    mocks.open.mockResolvedValue(week())
    mocks.close.mockResolvedValue(week())
    mocks.confirmSchool.mockResolvedValue(week())
    mocks.removeSchool.mockResolvedValue(week())
    mocks.check.mockResolvedValue(week())
    mocks.returnWeek.mockResolvedValue(week())
  })

  it('saves inline week dates without a reason', async () => {
    renderSection()

    pickDay('Начало недели 1', '2026-09-09')
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить даты' }))

    await waitFor(() =>
      expect(mocks.correct).toHaveBeenCalledWith({
        id: 7,
        payload: {
          weeks: [
            { id: 10, starts_on: '2026-09-09', ends_on: '2026-09-14' },
            { id: 11, starts_on: '2026-09-15', ends_on: '2026-09-21' },
          ],
        },
      }),
    )
  })

  it('does not save a reversed date range', () => {
    renderSection()

    pickDay('Начало недели 1', '2026-09-20')
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить даты' }))

    expect(
      screen.getByText('Дата окончания недели раньше даты начала.'),
    ).toBeInTheDocument()
    expect(mocks.correct).not.toHaveBeenCalled()
  })

  it('does not save a gap between weeks', () => {
    renderSection()

    pickDay('Конец недели 1', '2026-09-13')
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить даты' }))

    expect(
      screen.getByText('Недели должны идти подряд без разрывов и пересечений.'),
    ).toBeInTheDocument()
    expect(mocks.correct).not.toHaveBeenCalled()
  })

  it('adds a week immediately with default dates', async () => {
    renderSection()

    fireEvent.click(screen.getByRole('button', { name: 'Добавить неделю' }))

    await waitFor(() =>
      expect(mocks.correct).toHaveBeenCalledWith({
        id: 7,
        payload: {
          weeks: [
            { id: 10, starts_on: '2026-09-08', ends_on: '2026-09-14' },
            { id: 11, starts_on: '2026-09-15', ends_on: '2026-09-21' },
          ],
          add_weeks: [{ starts_on: '2026-09-22', ends_on: '2026-09-28' }],
        },
      }),
    )
  })

  it('deletes the last week after confirmation, without a reason', async () => {
    renderSection()

    fireEvent.click(screen.getByRole('button', { name: 'Удалить' }))

    const confirm = screen.getByRole('dialog')
    fireEvent.click(within(confirm).getByRole('button', { name: 'Удалить' }))

    await waitFor(() =>
      expect(mocks.correct).toHaveBeenCalledWith({
        id: 7,
        payload: {
          weeks: [{ id: 10, starts_on: '2026-09-08', ends_on: '2026-09-14' }],
          delete_week_ids: [11],
        },
      }),
    )
  })

  it('warns about the data of a filled week before deletion', () => {
    const item = diary()
    item.weeks[1] = {
      ...item.weeks[1],
      status: 'submitted',
      student_comment: 'Комментарий студента',
      reviewer_comment: 'Комментарий проверяющего',
      submission_open_until: '2026-09-20',
      report: { download_url: '/report', file_name: 'report.pdf' },
      school_confirmations: [
        {
          id: 1,
          comment: null,
          user: { id: 2, full_name: 'Внешний проверяющий' },
          created_at: null,
        },
      ],
    }

    renderSection(item)

    fireEvent.click(screen.getByRole('button', { name: 'Удалить' }))

    const confirm = screen.getByRole('dialog')
    expect(within(confirm).getByText('Будут удалены:')).toBeInTheDocument()
    expect(within(confirm).getByText(/статус недели: Сдан;/)).toBeInTheDocument()
    expect(within(confirm).getByText('файл отчёта;')).toBeInTheDocument()
    expect(within(confirm).getByText('комментарий студента;')).toBeInTheDocument()
    expect(within(confirm).getByText('комментарий проверяющего;')).toBeInTheDocument()
    expect(within(confirm).getByText('подтверждения школы: 1;')).toBeInTheDocument()
    expect(within(confirm).getByText('окно сдачи до 20.09.2026.')).toBeInTheDocument()
  })

  it('keeps the delete dialog open and shows the API error', async () => {
    mocks.correct.mockRejectedValue(
      new ApiError('Нельзя удалить все недели дневника.', 422, 'last_week_required'),
    )

    renderSection()

    fireEvent.click(screen.getByRole('button', { name: 'Удалить' }))

    const confirm = screen.getByRole('dialog')
    fireEvent.click(within(confirm).getByRole('button', { name: 'Удалить' }))

    await waitFor(() =>
      expect(
        screen.getByText('Нельзя удалить все недели дневника.'),
      ).toBeInTheDocument(),
    )
    expect(screen.getByRole('dialog')).toBeInTheDocument()
  })

  it('disables add, save and the last-week delete while a period mutation is pending', () => {
    mocks.correctPending = true

    renderSection()

    expect(screen.getByRole('button', { name: 'Удалить' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Добавить неделю' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Сохранить даты' })).toBeDisabled()
  })

  it('does not dismiss the delete dialog while the period mutation is pending', () => {
    const { client, rerender } = renderSection()

    fireEvent.click(screen.getByRole('button', { name: 'Удалить' }))
    expect(screen.getByRole('dialog')).toBeInTheDocument()

    mocks.correctPending = true
    rerender(
      <QueryClientProvider client={client}>
        <DiaryWeeksSection diary={diary()} isStudentOwner={false} />
      </QueryClientProvider>,
    )

    fireEvent.keyDown(document, { key: 'Escape' })
    fireEvent.pointerDown(document.body)
    fireEvent.click(screen.getByRole('button', { name: 'Закрыть окно' }))

    expect(screen.getByRole('dialog')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Удаление…' })).toBeDisabled()
  })

  it('opens only one inline submission form at a time', () => {
    const item = diary()
    item.weeks[0] = { ...item.weeks[0], can_open_submission: true }
    item.weeks[1] = { ...item.weeks[1], can_open_submission: true }

    renderSection(item)

    fireEvent.click(screen.getAllByRole('button', { name: 'Открыть сдачу' })[0])
    expect(screen.getByLabelText('Открыть сдачу до')).toHaveAttribute('id', 'open-until-10')

    fireEvent.click(screen.getAllByRole('button', { name: 'Открыть сдачу' }).at(-1)!)
    expect(screen.getByLabelText('Открыть сдачу до')).toHaveAttribute('id', 'open-until-11')
  })

  it('closes a submission window through the mutation', async () => {
    const item = diary()
    item.weeks[1] = {
      ...item.weeks[1],
      is_open_for_submission: true,
      submission_open_until: '2026-09-20',
      can_close_submission: true,
    }

    renderSection(item)

    fireEvent.click(screen.getByRole('button', { name: 'Закрыть сдачу' }))

    await waitFor(() => expect(mocks.close).toHaveBeenCalledWith(11))
  })

  it('limits the return comment to 500 characters', () => {
    const item = diary()
    item.weeks[0] = {
      ...item.weeks[0],
      status: 'submitted',
      can_return: true,
    }

    renderSection(item)
    fireEvent.click(screen.getByRole('button', { name: 'Вернуть на доработку' }))

    expect(screen.getByLabelText('Что исправить')).toHaveAttribute('maxlength', '500')
  })

  it('requires a meaningful return comment before sending', async () => {
    const item = diary()
    item.weeks[0] = {
      ...item.weeks[0],
      status: 'submitted',
      can_return: true,
    }

    renderSection(item)
    fireEvent.click(screen.getByRole('button', { name: 'Вернуть на доработку' }))

    const dialog = screen.getByRole('dialog')
    fireEvent.change(within(dialog).getByLabelText('Что исправить'), {
      target: { value: 'ok' },
    })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Вернуть' }))

    expect(
      await screen.findByText('Опишите, что нужно исправить (минимум 5 символов).'),
    ).toBeInTheDocument()
    expect(mocks.returnWeek).not.toHaveBeenCalled()
  })

  it('maps a return server field error to the comment', async () => {
    mocks.returnWeek.mockRejectedValue(
      new ApiError('Проверьте поля', 422, undefined, {
        reviewer_comment: ['Комментарий отклонён сервером.'],
      }),
    )
    const item = diary()
    item.weeks[0] = {
      ...item.weeks[0],
      status: 'submitted',
      can_return: true,
    }

    renderSection(item)
    fireEvent.click(screen.getByRole('button', { name: 'Вернуть на доработку' }))

    const dialog = screen.getByRole('dialog')
    fireEvent.change(within(dialog).getByLabelText('Что исправить'), {
      target: { value: 'Исправьте отчёт' },
    })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Вернуть' }))

    expect(await screen.findByText('Комментарий отклонён сервером.')).toBeInTheDocument()
  })

  it('renders the school confirmation column for every role', () => {
    renderSection()

    expect(
      screen.getByRole('columnheader', { name: 'Подтверждение школы' }),
    ).toBeInTheDocument()
  })

  it('opens the school form and sends the optional comment', async () => {
    const item = diary()
    item.weeks[0] = { ...item.weeks[0], can_confirm_school: true }

    renderSection(item)

    fireEvent.click(screen.getByRole('button', { name: 'Подтвердить неделю' }))

    const comment = screen.getByLabelText('Комментарий (необязательно)')
    fireEvent.change(comment, { target: { value: 'Замечаний нет' } })

    const formRow = comment.closest('tr')
    expect(formRow).not.toBeNull()
    fireEvent.click(
      within(formRow as HTMLElement).getByRole('button', { name: 'Подтвердить неделю' }),
    )

    await waitFor(() =>
      expect(mocks.confirmSchool).toHaveBeenCalledWith({
        weekId: 10,
        comment: 'Замечаний нет',
      }),
    )
  })

  it('keeps only one inline editor open across window and school', () => {
    const item = diary()
    item.weeks[0] = {
      ...item.weeks[0],
      can_open_submission: true,
      can_confirm_school: true,
    }

    renderSection(item)

    fireEvent.click(screen.getByRole('button', { name: 'Открыть сдачу' }))
    expect(screen.getByLabelText('Открыть сдачу до')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Подтвердить неделю' }))

    expect(screen.queryByLabelText('Открыть сдачу до')).not.toBeInTheDocument()
    expect(screen.getByLabelText('Комментарий (необязательно)')).toBeInTheDocument()
  })

  it('removes an own school confirmation after confirmation', async () => {
    const item = diary()
    item.weeks[0] = {
      ...item.weeks[0],
      school_confirmed: true,
      school_confirmations: [
        {
          id: 1,
          comment: 'Замечаний нет',
          user: { id: 1, full_name: 'Представитель школы' },
          created_at: null,
        },
      ],
      can_remove_school_confirmation: true,
    }

    renderSection(item)

    fireEvent.click(screen.getByRole('button', { name: 'Снять подтверждение' }))
    fireEvent.click(
      within(screen.getByRole('dialog')).getByRole('button', { name: 'Удалить' }),
    )

    await waitFor(() => expect(mocks.removeSchool).toHaveBeenCalledWith(10))
  })

  it('keeps the table read-only without the correction permission', () => {
    renderSection({ ...diary(), can_correct_period: false })

    expect(screen.queryByLabelText('Начало недели 1')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Добавить неделю' })).not.toBeInTheDocument()
  })
})
