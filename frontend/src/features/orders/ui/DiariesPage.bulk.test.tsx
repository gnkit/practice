import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter, useLocation, useNavigate } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-error'
import type { RemoteSelectProps } from '@/shared/ui/RemoteSelect'
import type * as OrdersModule from '../model/useOrders'
import type { DiaryItem, DiaryWeekItem, OrderItem } from '../api/ordersApi'
import { DiariesPage } from './DiariesPage'

vi.mock('@/shared/ui/RemoteSelect', () => ({
  RemoteSelect: ({ id, label, value, onChange, placeholder }: RemoteSelectProps) => (
    <div>
      <label htmlFor={id}>{label}</label>
      <select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">{placeholder}</option>
        <option value="1">DEMO-1</option>
      </select>
    </div>
  ),
}))

const mocks = vi.hoisted(() => ({
  bulk: vi.fn(),
  rows: [] as DiaryItem[],
  orders: [] as OrderItem[],
  pending: false,
}))

function isoInDays(days: number): string {
  const date = new Date()
  date.setDate(date.getDate() + days)

  const pad = (value: number) => String(value).padStart(2, '0')

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function eligibleWeek(overrides: Partial<DiaryWeekItem> = {}): DiaryWeekItem {
  return {
    id: 100,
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
    confirmations: [],
    confirmed: false,
    can_confirm: false,
    can_remove_confirmation: false,
    report: null,
    ...overrides,
  }
}

function diary(id: number, fullName: string, overrides: Partial<DiaryItem> = {}): DiaryItem {
  return {
    id,
    starts_on: '2026-01-05',
    ends_on: '2026-01-18',
    final_grade: null,
    final_grade_pending: false,
    pending_reviewers: [],
    pending_reviewers_count: 0,
    status: 'in_progress',
    assignment: {
      id: id * 10,
      order: { id: 1, number: 'DEMO-1' },
      student: { id: id * 100, full_name: fullName, iin: '990000000001' },
      institution: { id: 1, name: 'Организация' },
      tutor: { id: 500, full_name: 'Пётр Тьюторов', iin: '990000000002' },
    },
    weeks: [eligibleWeek({ id: id * 10 + 1 })],
    reviewers: [],
    school_characteristic_file: null,
    can_manage_school_characteristic: false,
    all_weeks_checked: false,
    is_period_locked: false,
    can_manage: false,
    can_update_dates: false,
    can_extend_submission: true,
    can_correct_period: false,
    can_manage_reviewers: false,
    can_correct_reviewers: false,
    can_change_tutor: false,
    can_invite_reviewer: false,
    can_publish: false,
    publish_blockers: [],
    created_at: null,
    ...overrides,
  }
}

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useResourceList: (resource: string) => {
      const rows = resource === 'orders' ? mocks.orders : mocks.rows
      return {
        rows,
        meta: { current_page: 1, last_page: 1, total: rows.length, per_page: 20 },
        isLoading: false,
        error: null,
        refetch: () => {},
      }
    },
    useBulkOpenSubmission: () => ({ mutateAsync: mocks.bulk, isPending: mocks.pending }),
  }
})

let permissions: string[] = []

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { id: 1, permissions } }),
}))

function renderPage() {
  return render(
    <MemoryRouter>
      <DiariesPage />
    </MemoryRouter>,
  )
}

function NavProbe() {
  const navigate = useNavigate()
  const location = useLocation()

  return (
    <div>
      <button type="button" onClick={() => navigate('/diaries')}>
        to-empty
      </button>
      <button type="button" onClick={() => navigate('/diaries?status=submitted&page=2')}>
        to-page-2
      </button>
      <span data-testid="location">{location.search}</span>
    </div>
  )
}

function openBulkDialog() {
  fireEvent.click(screen.getByRole('button', { name: /Продлить просроченные/ }))
}

function fillDialog() {
  fireEvent.click(screen.getByLabelText('Открываю сдачу для выбранных студентов'))
}

describe('DiariesPage bulk submission extension', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.pending = false
    permissions = ['diaries.view', 'diaries.extend_submission']
    mocks.rows = [diary(1, 'Иван Студентов'), diary(2, 'Пётр Студентов')]
    mocks.orders = [
      {
        id: 1,
        number: 'DEMO-1',
        type: 'direction',
        status: 'draft',
        faculty_id: null,
        department_id: null,
        academic_year: null,
        semester: null,
        practice_type_id: null,
        locale: 'kk',
        title: null,
        registered_at: null,
        document_status: 'none',
        document_error: null,
        has_document: false,
        has_docx: false,
        has_pdf: false,
        assignments_count: 1,
        students_count: 0,
        sections_count: 0,
        can_edit: false,
        can_delete: false,
        periods: [],
        created_at: null,
      },
    ]
  })

  it('shows selection, a hint and the counter to window-extension actors', () => {
    renderPage()

    expect(
      screen.getByText('Отметьте дневники в списке, чтобы продлить сдачу.'),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }),
    ).toBeInTheDocument()

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }))

    expect(screen.getByRole('button', { name: 'Продлить просроченные (1)' })).toBeInTheDocument()
  })

  it('hides selection from plain diary readers', () => {
    permissions = ['diaries.view']

    renderPage()

    expect(screen.queryByRole('button', { name: /Продлить просроченные/ })).not.toBeInTheDocument()
    expect(
      screen.queryByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }),
    ).not.toBeInTheDocument()
  })

  it('sends the selected diaries with a common deadline', async () => {
    mocks.bulk.mockResolvedValue({ opened: 3, weeks: [], skipped: [] })
    const until = isoInDays(7)

    renderPage()

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }))
    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Пётр Студентов' }))
    openBulkDialog()

    const dialog = screen.getByRole('dialog')
    expect(dialog).toHaveTextContent('Иван Студентов')
    expect(dialog).toHaveTextContent('Пётр Студентов')

    fillDialog()
    fireEvent.click(screen.getByRole('button', { name: /^Продлить$/ }))

    await waitFor(() =>
      expect(mocks.bulk).toHaveBeenCalledWith({
        diary_ids: [1, 2],
        until,
      }),
    )

    // A successful group extension clears the row selection.
    await waitFor(() => {
      expect(
        screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }),
      ).not.toBeChecked()
    })
  })

  it('requires the confirmation checkbox before sending', async () => {
    renderPage()

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }))
    openBulkDialog()

    fireEvent.click(screen.getByRole('button', { name: /^Продлить$/ }))

    expect(await screen.findByText('Подтвердите продление сроков сдачи.')).toBeInTheDocument()
    expect(mocks.bulk).not.toHaveBeenCalled()
  })

  it('keeps an out-of-scope 403 inside the dialog', async () => {
    mocks.bulk.mockRejectedValue(
      new ApiError('Дневник недоступен для вашей роли.', 403, 'diary_not_available'),
    )

    renderPage()

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }))
    openBulkDialog()
    fillDialog()
    fireEvent.click(screen.getByRole('button', { name: /^Продлить$/ }))

    await waitFor(() =>
      expect(screen.getByText('Дневник недоступен для вашей роли.')).toBeInTheDocument(),
    )
    expect(screen.getByRole('dialog')).toBeInTheDocument()
  })

  it('maps a server field error to the deadline', async () => {
    mocks.bulk.mockRejectedValue(
      new ApiError('Проверьте поля', 422, undefined, {
        until: ['Срок слишком поздний.'],
      }),
    )

    renderPage()

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }))
    openBulkDialog()
    fillDialog()
    fireEvent.click(screen.getByRole('button', { name: /^Продлить$/ }))

    expect(await screen.findByText('Срок слишком поздний.')).toBeInTheDocument()
  })

  it('disables rows the actor cannot extend', () => {
    mocks.rows = [
      diary(1, 'Иван Студентов'),
      diary(2, 'Пётр Студентов', { can_extend_submission: false }),
      diary(3, 'Без черновиков', {
        weeks: [
          eligibleWeek({
            id: 31,
            submission_open_until: '2026-01-20',
            submission_state: 'open',
            is_open_for_submission: true,
          }),
        ],
      }),
    ]

    renderPage()

    expect(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' })).toBeEnabled()
    expect(screen.getByRole('checkbox', { name: 'Выбрать дневник: Пётр Студентов' })).toBeDisabled()
    expect(screen.getByRole('checkbox', { name: 'Выбрать дневник: Без черновиков' })).toBeDisabled()
  })

  it('selects a previously extended week after its window expired again', () => {
    mocks.rows = [
      diary(1, 'Иван Студентов', {
        weeks: [
          eligibleWeek({
            id: 11,
            submission_open_until: isoInDays(-2),
            submission_state: 'closed',
            is_open_for_submission: false,
          }),
        ],
      }),
    ]

    renderPage()

    expect(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' })).toBeEnabled()
  })

  it('caps the page selection at the server limit', async () => {
    mocks.bulk.mockResolvedValue({ opened: 10, weeks: [], skipped: [] })
    mocks.rows = Array.from({ length: 101 }, (_, index) => diary(index + 1, `Студент ${index + 1}`))

    renderPage()

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать всех на странице' }))
    openBulkDialog()
    fillDialog()
    fireEvent.click(screen.getByRole('button', { name: /^Продлить$/ }))

    await waitFor(() => expect(mocks.bulk).toHaveBeenCalled())

    const payload = mocks.bulk.mock.calls[0]![0] as { diary_ids: number[] }
    expect(payload.diary_ids).toHaveLength(100)
  })

  it('clears hidden selection when the order filter changes', () => {
    permissions = ['diaries.view', 'orders.view', 'diaries.extend_submission']

    renderPage()

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }))
    expect(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' })).toBeChecked()

    fireEvent.change(screen.getByLabelText('Приказ'), {
      target: { value: '1' },
    })

    expect(
      screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }),
    ).not.toBeChecked()
  })

  it('clears selection on every filter change', () => {
    permissions = ['diaries.view', 'orders.view', 'diaries.extend_submission']

    renderPage()

    for (const label of ['Приказ', 'Студент', 'Организация', 'Тьютор']) {
      const checkbox = screen.getByRole('checkbox', {
        name: 'Выбрать дневник: Иван Студентов',
      })
      fireEvent.click(checkbox)
      expect(checkbox).toBeChecked()

      fireEvent.change(screen.getByLabelText(label), { target: { value: '1' } })

      expect(
        screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }),
      ).not.toBeChecked()
      expect(
        screen.queryByRole('button', { name: 'Продлить просроченные (1)' }),
      ).not.toBeInTheDocument()
    }

    const checkbox = screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' })
    fireEvent.click(checkbox)
    expect(checkbox).toBeChecked()

    fireEvent.change(screen.getByLabelText('Статус'), { target: { value: 'submitted' } })

    expect(
      screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }),
    ).not.toBeChecked()
    expect(
      screen.queryByRole('button', { name: 'Продлить просроченные (1)' }),
    ).not.toBeInTheDocument()
  })

  it('disables Cancel while the group extension is pending', () => {
    const page = renderPage()

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }))
    openBulkDialog()

    mocks.pending = true
    page.rerender(
      <MemoryRouter>
        <DiariesPage />
      </MemoryRouter>,
    )

    const dialog = screen.getByRole('dialog')
    expect(within(dialog).getByRole('button', { name: 'Отмена' })).toBeDisabled()
  })

  it('explains when no diary can be extended', () => {
    mocks.rows = [diary(1, 'Иван Студентов', { can_extend_submission: false })]

    renderPage()

    expect(
      screen.getByText('Нет дневников для продления: окна уже открыты или нет прав.'),
    ).toBeInTheDocument()
    expect(screen.getByRole('checkbox', { name: 'Выбрать всех на странице' })).toBeDisabled()
    expect(screen.getByRole('button', { name: /Продлить просроченные/ })).toBeDisabled()
  })

  it('drops a selected row that stops being extendable after a refetch', async () => {
    const page = renderPage()

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }))
    expect(screen.getByRole('button', { name: 'Продлить просроченные (1)' })).toBeInTheDocument()

    mocks.rows = [diary(1, 'Иван Студентов', { can_extend_submission: false })]

    page.rerender(
      <MemoryRouter>
        <DiariesPage />
      </MemoryRouter>,
    )

    await waitFor(() => {
      expect(
        screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }),
      ).not.toBeChecked()
    })
  })

  it('clears hidden selection when URL filters change without an onChange', () => {
    permissions = ['diaries.view', 'orders.view', 'diaries.extend_submission']

    render(
      <MemoryRouter initialEntries={['/diaries?status=submitted']}>
        <DiariesPage />
        <NavProbe />
      </MemoryRouter>,
    )

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }))
    expect(screen.getByRole('button', { name: 'Продлить просроченные (1)' })).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'to-empty' }))

    expect(
      screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }),
    ).not.toBeChecked()
    expect(
      screen.queryByRole('button', { name: 'Продлить просроченные (1)' }),
    ).not.toBeInTheDocument()
  })

  it('keeps selection when the URL changes only the page', () => {
    permissions = ['diaries.view', 'orders.view', 'diaries.extend_submission']

    render(
      <MemoryRouter initialEntries={['/diaries?status=submitted']}>
        <DiariesPage />
        <NavProbe />
      </MemoryRouter>,
    )

    fireEvent.click(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' }))
    fireEvent.click(screen.getByRole('button', { name: 'to-page-2' }))

    expect(screen.getByRole('checkbox', { name: 'Выбрать дневник: Иван Студентов' })).toBeChecked()
    expect(screen.getByRole('button', { name: 'Продлить просроченные (1)' })).toBeInTheDocument()
  })
})
