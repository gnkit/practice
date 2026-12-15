import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type * as ReactRouter from 'react-router-dom'
import type { OrderDetailItem } from '../api/ordersApi'
import { OrderReviewPage } from './OrderReviewPage'

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { id: 9 } }),
}))

vi.mock('react-router-dom', async (importOriginal) => {
  const actual = await importOriginal<typeof ReactRouter>()

  return {
    ...actual,
    useParams: () => ({ id: '5' }),
  }
})

vi.mock('../api/ordersApi', () => ({
  getOrderDetail: vi.fn(),
  orderGeneratedDocumentUrl: (id: number, format: string) =>
    `/api/v1/orders/${id}/document/${format}`,
  approveOrder: vi.fn(),
  returnOrder: vi.fn(),
  signOrder: vi.fn(),
  submitOrder: vi.fn(),
  withdrawOrder: vi.fn(),
  reopenOrder: vi.fn(),
  revertSignOrder: vi.fn(),
}))

function order(overrides: Partial<OrderDetailItem> = {}): OrderDetailItem {
  return {
    id: 5,
    number: null,
    type: 'direction',
    status: 'on_approval',
    faculty_id: 6,
    department_id: 33,
    academic_year: '2025-2026',
    semester: 1,
    practice_type_id: null,
    locale: 'ru',
    title: 'Приказ практики',
    registered_at: null,
    document_status: 'none',
    document_error: null,
    has_document: false,
    has_docx: false,
    has_pdf: false,
    assignments_count: 0,
    students_count: 1,
    sections_count: 0,
    can_edit: false,
    can_delete: false,
    can_approve: true,
    can_return: true,
    periods: [],
    created_at: null,
    preamble: 'БҰЙЫРАМЫН:',
    basis: null,
    signatory_label: 'Ректор',
    sections: [],
    approvals: [
      {
        id: 1,
        round: 1,
        step: 1,
        role: 'department_head',
        decision: 'approved',
        user_id: 9,
        user_name: 'Иванов Иван',
        acted_by_id: 10,
        acted_by_name: 'Администратор Системы',
        comment: 'Согласовано за отсутствующего',
        decided_at: '2026-12-15T10:00:00+05:00',
      },
    ],
    ...overrides,
  } as OrderDetailItem
}

describe('OrderReviewPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('renders the read-only review page with timeline and approver actions', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.getOrderDetail).mockResolvedValue(order())
    const client = new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    })

    render(
      <QueryClientProvider client={client}>
        <MemoryRouter>
          <OrderReviewPage />
        </MemoryRouter>
      </QueryClientProvider>,
    )

    expect(await screen.findByText('Приказ практики')).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Конструктор' })).not.toBeInTheDocument()
    expect(screen.getByText('Действие выполнил(а): Администратор Системы')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Согласовать' })).toBeInTheDocument()
  })

  it('refreshes the order after a decision', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.getOrderDetail).mockResolvedValue(order())
    vi.mocked(api.approveOrder).mockResolvedValue(order({ status: 'approved' }))
    const client = new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    })

    render(
      <QueryClientProvider client={client}>
        <MemoryRouter>
          <OrderReviewPage />
        </MemoryRouter>
      </QueryClientProvider>,
    )

    fireEvent.click(await screen.findByRole('button', { name: 'Согласовать' }))
    const dialog = await screen.findByRole('dialog')
    fireEvent.click(withinDialog(dialog, 'Согласовать'))

    await waitFor(() => expect(api.approveOrder).toHaveBeenCalledWith(5, undefined))
    await waitFor(() => expect(api.getOrderDetail).toHaveBeenCalledTimes(2))
  })
})

function withinDialog(dialog: HTMLElement, name: string): HTMLElement {
  const buttons = Array.from(dialog.querySelectorAll('button')).filter(
    (button) => button.textContent?.trim() === name,
  )
  const button = buttons[buttons.length - 1]

  if (button === undefined) {
    throw new Error(`Button ${name} not found`)
  }

  return button
}
