import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { RemoteSelectProps } from '@/shared/ui/RemoteSelect'
import type * as OrdersModule from '../model/useOrders'
import type { AssignmentItem, OrdersQuery } from '../api/ordersApi'
import { AssignmentsPage } from './AssignmentsPage'

const mocks = vi.hoisted(() => ({
  queries: [] as OrdersQuery[],
}))

let rowOverrides: Partial<AssignmentItem> = {}

vi.mock('@/shared/ui/RemoteSelect', () => ({
  RemoteSelect: ({ id, label, value, onChange, placeholder, queryKey }: RemoteSelectProps) => (
    <div>
      <label htmlFor={id}>{label}</label>
      <select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">{placeholder}</option>
        <option value="10">Вариант 10</option>
      </select>
      <span data-testid={`${id}-query-key`}>{queryKey}</span>
    </div>
  ),
}))

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useResourceList: (_resource: string, query: OrdersQuery = {}) => {
      mocks.queries.push(query)

      return {
        rows: [assignment(rowOverrides)],
        meta: {
          current_page: query.page ?? 1,
          last_page: 3,
          total: 60,
          per_page: 20,
        },
        isLoading: false,
        error: null,
        refetch: () => {},
      }
    },
    useUpdateResource: () => ({ mutateAsync: vi.fn(), isPending: false }),
    useDeleteResource: () => ({ mutateAsync: vi.fn(), isPending: false }),
    useBulkPreview: () => ({ mutateAsync: vi.fn(), isPending: false }),
    useBulkCreate: () => ({ mutateAsync: vi.fn(), isPending: false }),
    useOrderDetails: () => ({ order: null, isLoading: false, error: null }),
  }
})

let permissions: string[] = []

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { id: 1, permissions } }),
}))

function assignment(overrides: Partial<AssignmentItem> = {}): AssignmentItem {
  return {
    id: 1,
    order: { id: 1, number: 'DEMO-1' },
    student: { id: 100, full_name: 'Иван Студентов', iin: '990000000001' },
    institution: { id: 1, name: 'Организация' },
    tutor: { id: 200, full_name: 'Пётр Тьюторов', iin: '990000000002' },
    starts_on: '2026-01-05',
    ends_on: '2026-01-18',
    is_locked: false,
    can_update: false,
    can_delete: false,
    can_change_tutor: false,
    created_at: null,
    ...overrides,
  }
}

function renderPage() {
  return render(
    <MemoryRouter>
      <AssignmentsPage />
    </MemoryRouter>,
  )
}

function lastQuery(): OrdersQuery {
  return mocks.queries[mocks.queries.length - 1] ?? {}
}

function goToNextPage() {
  fireEvent.click(screen.getByRole('button', { name: 'Вперёд' }))
}

describe('AssignmentsPage filters', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.queries = []
    rowOverrides = {}
    permissions = ['orders.view']
  })

  it('searches orders on the server and resets the page', async () => {
    renderPage()

    goToNextPage()
    await waitFor(() => expect(lastQuery().page).toBe(2))

    fireEvent.change(screen.getByLabelText('Приказ'), { target: { value: '10' } })

    await waitFor(() => {
      expect(lastQuery().page).toBe(1)
      expect(lastQuery().filter?.order_id).toBe('10')
    })

    expect(screen.getByTestId('assignments-order-query-key')).toHaveTextContent('orders')
  })

  it('sends the student, institution and tutor filters with page one', async () => {
    renderPage()

    fireEvent.change(screen.getByLabelText('Студент'), { target: { value: '10' } })
    await waitFor(() => {
      expect(lastQuery().page).toBe(1)
      expect(lastQuery().filter?.student_id).toBe('10')
    })
    expect(screen.getByTestId('assignments-student-query-key')).toHaveTextContent(
      'users-student',
    )

    goToNextPage()
    await waitFor(() => expect(lastQuery().page).toBe(2))

    fireEvent.change(screen.getByLabelText('Организация'), { target: { value: '10' } })
    await waitFor(() => {
      expect(lastQuery().page).toBe(1)
      expect(lastQuery().filter?.institution_id).toBe('10')
    })

    goToNextPage()
    await waitFor(() => expect(lastQuery().page).toBe(2))

    fireEvent.change(screen.getByLabelText('Тьютор'), { target: { value: '10' } })
    await waitFor(() => {
      expect(lastQuery().page).toBe(1)
      expect(lastQuery().filter?.tutor_id).toBe('10')
    })
    expect(screen.getByTestId('assignments-tutor-query-key')).toHaveTextContent(
      'users-teacher',
    )
  })

  it('clears all four filters and the page', async () => {
    renderPage()

    fireEvent.change(screen.getByLabelText('Приказ'), { target: { value: '10' } })
    fireEvent.change(screen.getByLabelText('Студент'), { target: { value: '10' } })
    fireEvent.change(screen.getByLabelText('Организация'), { target: { value: '10' } })
    fireEvent.change(screen.getByLabelText('Тьютор'), { target: { value: '10' } })

    await waitFor(() => expect(lastQuery().filter?.tutor_id).toBe('10'))

    goToNextPage()
    await waitFor(() => expect(lastQuery().page).toBe(2))

    fireEvent.click(screen.getByRole('button', { name: 'Сбросить' }))

    await waitFor(() => {
      expect(lastQuery().page).toBe(1)
      expect(lastQuery().filter).toEqual({
        order_id: undefined,
        student_id: undefined,
        institution_id: undefined,
        tutor_id: undefined,
      })
    })
  })

  it('shows edit after activity but hides delete for non-admin staff', () => {
    permissions = ['orders.view', 'assignments.manage']
    rowOverrides = { is_locked: true, can_update: true, can_delete: false }

    renderPage()

    expect(screen.getByRole('button', { name: 'Изменить' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Удалить' })).not.toBeInTheDocument()
  })

  it('shows delete for an admin after activity', () => {
    permissions = ['orders.view', 'assignments.manage']
    rowOverrides = { is_locked: true, can_update: true, can_delete: true }

    renderPage()

    expect(screen.getByRole('button', { name: 'Изменить' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Удалить' })).toBeInTheDocument()
  })

  it('shows the student as read-only in the edit dialog', () => {
    permissions = ['orders.view', 'assignments.manage']
    rowOverrides = { can_update: true }

    renderPage()

    fireEvent.click(screen.getByRole('button', { name: 'Изменить' }))

    const dialog = screen.getByRole('dialog')
    const student = within(dialog).getByLabelText('Студент')

    expect(student).toBeDisabled()
    expect(within(dialog).queryByRole('combobox', { name: 'Студент' })).not.toBeInTheDocument()
    expect(dialog.querySelectorAll('input[type="date"]')).toHaveLength(0)
  })
})
