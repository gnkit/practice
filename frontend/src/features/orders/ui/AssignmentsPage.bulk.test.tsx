import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { RemoteSelectProps } from '@/shared/ui/RemoteSelect'
import type * as OrdersModule from '../model/useOrders'
import type { AssignmentItem } from '../api/ordersApi'
import { AssignmentsPage } from './AssignmentsPage'

vi.mock('@/shared/ui/RemoteSelect', () => ({
  RemoteSelect: ({ id, label, value, onChange, placeholder }: RemoteSelectProps) => (
    <div>
      <label htmlFor={id}>{label}</label>
      <select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">{placeholder}</option>
        <option value="10">Вариант 10</option>
      </select>
    </div>
  ),
}))

vi.mock('@/features/users/ui/UserSelect', () => ({
  UserSelect: ({
    id,
    label,
    value,
    onChange,
    placeholder,
  }: {
    id: string
    label: string
    value: string
    onChange: (value: string) => void
    placeholder: string
  }) => (
    <div>
      <label htmlFor={id}>{label}</label>
      <select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">{placeholder}</option>
      </select>
    </div>
  ),
}))

type ListResourceMock = (
  resource: string,
  query?: unknown,
) => Promise<{
  data: AssignmentItem[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}>

const apiMocks = vi.hoisted(() => ({
  listResource: vi.fn() as unknown as ListResourceMock & {
    mockImplementation: (implementation: ListResourceMock) => void
    mock: { calls: unknown[][] }
  },
}))

vi.mock('../api/ordersApi', async (importOriginal) => {
  const original = (await importOriginal()) as Record<string, unknown>

  return {
    ...original,
    listResource: (resource: string, query?: unknown) => apiMocks.listResource(resource, query),
  }
})

let page = 1

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useResourceList: () => ({
      rows: [assignment(1, 'Иван Студентов'), assignment(2, 'Пётр Студентов')],
      meta: { current_page: page, last_page: 2, total: 4, per_page: 2 },
      isLoading: false,
      error: null,
      refetch: () => {},
    }),
    useUpdateResource: () => ({ mutateAsync: vi.fn(), isPending: false }),
    useDeleteResource: () => ({ mutateAsync: vi.fn(), isPending: false }),
    useBulkPreview: () => ({ mutateAsync: vi.fn(), isPending: false }),
    useBulkCreate: () => ({ mutateAsync: vi.fn(), isPending: false }),
    useOrderDetails: () => ({ order: null, isLoading: false, error: null }),
    useBulkAssignmentUpdatePreview: () => ({ mutateAsync: vi.fn(), isPending: false }),
    useBulkAssignmentUpdate: () => ({ mutateAsync: vi.fn(), isPending: false }),
  }
})

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { id: 1, permissions: ['orders.view', 'assignments.manage'] } }),
}))

function assignment(id: number, fullName: string): AssignmentItem {
  return {
    id,
    order: { id: 1, number: 'DEMO-1' },
    student: { id: 100 + id, full_name: fullName, iin: '990000000001' },
    institution: { id: 1, name: 'Организация' },
    tutor: { id: 2, full_name: 'Тьютор', iin: '990000000002' },
    starts_on: '2026-01-19',
    ends_on: '2026-02-01',
    is_locked: false,
    can_update: true,
    can_delete: false,
    can_change_tutor: true,
    created_at: null,
  }
}

function renderPage() {
  return render(
    <MemoryRouter>
      <AssignmentsPage />
    </MemoryRouter>,
  )
}

describe('AssignmentsPage bulk edit selection', () => {
  beforeEach(() => {
    page = 1
    vi.clearAllMocks()
    apiMocks.listResource.mockImplementation(async (resource: string, query?: unknown) => {
      void resource
      const current = (query as { page?: number } | undefined)?.page ?? 1

      return {
        data: current === 1 ? [assignment(1, 'Иван Студентов')] : [assignment(15, 'Третий')],
        meta: { current_page: current, last_page: 2, per_page: 100, total: 2 },
      }
    })
  })

  it('selects rows and opens the bulk dialog', async () => {
    renderPage()

    fireEvent.click(screen.getByLabelText('Выбрать назначение: Иван Студентов'))

    expect(screen.getByText('Выбрано: 1')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Изменить выбранные' }))

    expect(await screen.findByText('Изменить выбранные назначения')).toBeInTheDocument()
  })

  it('keeps the selection across page changes', async () => {
    renderPage()

    fireEvent.click(screen.getByLabelText('Выбрать назначение: Иван Студентов'))
    expect(screen.getByText('Выбрано: 1')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Вперёд' }))

    await waitFor(() => expect(screen.getByText('Выбрано: 1')).toBeInTheDocument())
  })

  it('selects all selectable rows on the page', () => {
    renderPage()

    fireEvent.click(screen.getByLabelText('Выбрать всех на странице'))

    expect(screen.getByText('Выбрано: 2')).toBeInTheDocument()
  })

  it('selects every filtered row across pages', async () => {
    renderPage()

    fireEvent.click(screen.getByRole('button', { name: /Выбрать все по фильтру/ }))

    expect(await screen.findByText('Выбрано: 2')).toBeInTheDocument()
    expect(apiMocks.listResource).toHaveBeenCalledTimes(2)
  })
})
