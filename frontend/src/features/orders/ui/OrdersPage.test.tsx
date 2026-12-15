import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type * as OrdersApiModule from '../api/ordersApi'
import type { OrderItem, OrdersQuery } from '../api/ordersApi'
import { OrdersPage } from './OrdersPage'

const mocks = vi.hoisted(() => ({
  query: [] as OrdersQuery[],
  delete: vi.fn(),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { permissions: ['orders.view', 'orders.approve'] } }),
}))

vi.mock('@/features/reference-data/ui/ReferenceSelect', () => ({
  ReferenceSelect: ({
    id,
    label,
    value,
    onChange,
  }: {
    id: string
    label: string
    value: string
    onChange: (value: string) => void
  }) => (
    <select
      id={id}
      aria-label={label}
      value={value}
      onChange={(event) => onChange(event.target.value)}
    >
      <option value="">Все факультеты</option>
      <option value="7">Факультет 7</option>
    </select>
  ),
}))

vi.mock('../model/useOrders', () => ({
  ordersKeys: { all: ['orders-data'] },
  useResourceList: (_resource: string, query: OrdersQuery) => {
    mocks.query.push(query)

    return {
      rows: [row()],
      meta: { current_page: query.page ?? 1, last_page: 2, total: 2, per_page: 20 },
      isLoading: false,
      error: null,
      refetch: vi.fn(),
    }
  },
  useDeleteResource: () => ({ mutateAsync: mocks.delete, isPending: false }),
}))

vi.mock('../api/ordersApi', async (importOriginal) => {
  const actual = await importOriginal<typeof OrdersApiModule>()

  return {
    ...actual,
    uploadOrderDocument: vi.fn(),
    orderGeneratedDocumentUrl: (id: number, format: string) =>
      `/api/v1/orders/${id}/document/${format}`,
  }
})

function row(overrides: Partial<OrderItem> = {}): OrderItem {
  return {
    id: 5,
    number: '582',
    type: 'direction',
    status: 'signed',
    faculty_id: 7,
    department_id: null,
    academic_year: '2025-2026',
    semester: 2,
    practice_type_id: null,
    faculty: { id: 7, name: 'Факультет 7' },
    period_starts_on: '2026-01-19',
    period_ends_on: '2026-05-01',
    locale: 'kk',
    title: 'Заголовок',
    registered_at: '2025-12-19',
    document_status: 'ready',
    document_error: null,
    has_document: true,
    has_docx: true,
    has_pdf: true,
    assignments_count: 0,
    students_count: 12,
    sections_count: 1,
    can_edit: false,
    can_delete: true,
    author: { id: 1, full_name: 'Автор Приказа' },
    periods: [],
    created_at: '2025-12-19T00:00:00Z',
    ...overrides,
  }
}

function renderPage() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })

  render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter>
        <OrdersPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('OrdersPage', () => {
  beforeEach(() => {
    mocks.query = []
    mocks.delete.mockReset()
  })

  it('shows date, faculty, author, period and document links', () => {
    renderPage()

    expect(screen.getByRole('columnheader', { name: 'Дата' })).toBeInTheDocument()
    expect(screen.getByRole('columnheader', { name: 'Факультет' })).toBeInTheDocument()
    expect(screen.getByRole('columnheader', { name: 'Автор' })).toBeInTheDocument()
    expect(screen.getByText('19.01.2026 — 01.05.2026')).toBeInTheDocument()
    expect(screen.getByRole('cell', { name: 'Факультет 7' })).toBeInTheDocument()
    expect(screen.getByText('Автор Приказа')).toBeInTheDocument()

    const docx = screen.getByRole('link', { name: 'DOCX' })
    const pdf = screen.getByRole('link', { name: 'PDF' })
    const scan = screen.getByRole('link', { name: 'Скан' })

    expect(docx.getAttribute('href')).toBe('/api/v1/orders/5/document/docx')
    expect(pdf.getAttribute('href')).toBe('/api/v1/orders/5/document/pdf')
    expect(scan.getAttribute('href')).toBe('/api/v1/orders/5/document/scan')
    expect(scan.getAttribute('rel')).toBe('noopener')

    // Read-only roles never get the constructor/upload actions.
    expect(screen.queryByRole('link', { name: 'Конструктор' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Загрузить скан' })).not.toBeInTheDocument()
    // But the assignments shortcut stays visible to every viewer.
    expect(screen.getByRole('link', { name: 'Назначения' })).toHaveAttribute(
      'href',
      '/assignments?order_id=5',
    )
  })

  it('sends type/status/faculty filters and resets to page 1', async () => {
    renderPage()

    fireEvent.click(screen.getByRole('button', { name: 'Вперёд' }))

    await waitFor(() => expect(mocks.query.at(-1)?.page).toBe(2))

    fireEvent.change(screen.getByLabelText('Тип'), { target: { value: 'direction' } })
    fireEvent.change(screen.getByLabelText('Статус'), { target: { value: 'signed' } })
    fireEvent.change(screen.getByLabelText('Факультет'), { target: { value: '7' } })

    await waitFor(() => {
      const last = mocks.query.at(-1)
      expect(last?.page).toBe(1)
      expect(last?.filter).toEqual({
        type: 'direction',
        status: 'signed',
        faculty_id: '7',
      })
    })
  })

  it('filters pending-me orders and links every row to the review page', async () => {
    renderPage()

    expect(screen.getByRole('link', { name: 'Просмотр' })).toHaveAttribute('href', '/orders/5')

    fireEvent.click(screen.getByRole('checkbox', { name: 'На согласовании у меня' }))

    await waitFor(() => expect(mocks.query.at(-1)?.filter?.pending_me).toBe('1'))
  })
})
