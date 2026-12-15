import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { OrderDetailItem } from '../api/ordersApi'
import { OrderApprovalPanel } from './OrderApprovalPanel'

vi.mock('../api/ordersApi', () => ({
  submitOrder: vi.fn(),
  approveOrder: vi.fn(),
  returnOrder: vi.fn(),
  signOrder: vi.fn(),
  withdrawOrder: vi.fn(),
  reopenOrder: vi.fn(),
  revertSignOrder: vi.fn(),
}))

function order(overrides: Partial<OrderDetailItem> = {}): OrderDetailItem {
  return {
    id: 5,
    number: '582',
    type: 'direction',
    status: 'on_approval',
    faculty_id: 6,
    department_id: 33,
    academic_year: '2025-2026',
    semester: 1,
    practice_type_id: null,
    locale: 'ru',
    title: 'Заголовок',
    registered_at: null,
    document_status: 'none',
    document_error: null,
    has_document: false,
    has_docx: false,
    has_pdf: false,
    assignments_count: 0,
    students_count: 1,
    sections_count: 1,
    can_edit: false,
    can_delete: false,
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
        decision: 'pending',
        user_id: 9,
        user_name: 'Иванов Иван',
        acted_by_id: null,
        acted_by_name: null,
        comment: null,
        decided_at: null,
      },
    ],
    ...overrides,
  } as OrderDetailItem
}

function renderPanel(detail: OrderDetailItem, onChanged = vi.fn()) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  })

  render(
    <QueryClientProvider client={client}>
      <OrderApprovalPanel order={detail} onChanged={onChanged} />
    </QueryClientProvider>,
  )

  return { onChanged }
}

describe('OrderApprovalPanel', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('approves the current step with an optional comment', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.approveOrder).mockResolvedValue(order({ status: 'on_approval' }))
    const { onChanged } = renderPanel(order({ can_approve: true, can_return: true }))

    expect(screen.getByText('Иванов Иван')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Согласовать' }))
    const dialog = await screen.findByRole('dialog')
    fireEvent.change(within(dialog).getByRole('textbox'), { target: { value: 'Хорошо' } })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Согласовать' }))

    await waitFor(() => expect(api.approveOrder).toHaveBeenCalledWith(5, 'Хорошо'))
    await waitFor(() => expect(onChanged).toHaveBeenCalled())
  })

  it('requires a five-character return comment', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.returnOrder).mockResolvedValue(order({ status: 'draft' }))
    renderPanel(order({ can_return: true }))

    fireEvent.click(screen.getByRole('button', { name: 'Вернуть' }))
    const dialog = await screen.findByRole('dialog')
    const confirm = within(dialog).getByRole('button', { name: 'Вернуть' })

    expect(confirm).toBeDisabled()
    fireEvent.change(within(dialog).getByRole('textbox'), { target: { value: 'Исправить' } })
    expect(confirm).toBeEnabled()
    fireEvent.click(confirm)

    await waitFor(() => expect(api.returnOrder).toHaveBeenCalledWith(5, 'Исправить'))
  })

  it('registers and signs an approved order with number and date', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.signOrder).mockResolvedValue(order({ status: 'signed' }))
    renderPanel(
      order({
        status: 'approved',
        can_sign: true,
        number: '582',
        registered_at: '2025-12-19',
      }),
    )

    fireEvent.click(screen.getByRole('button', { name: 'Зарегистрировать и подписать' }))
    const dialog = await screen.findByRole('dialog')
    fireEvent.click(within(dialog).getByRole('button', { name: 'Зарегистрировать и подписать' }))

    await waitFor(() =>
      expect(api.signOrder).toHaveBeenCalledWith(5, {
        number: '582',
        registered_at: '2025-12-19',
      }),
    )
  })

  it('shows the actual actor when an admin acted as an override', () => {
    renderPanel(
      order({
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
            comment: null,
            decided_at: '2026-12-15T10:00:00+05:00',
          },
        ],
      }),
    )

    expect(screen.getByText('Действие выполнил(а): Администратор Системы')).toBeInTheDocument()
  })

  it('reverts a signed order by one step for an admin without a reason', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.revertSignOrder).mockResolvedValue(order({ status: 'approved' }))
    renderPanel(order({ status: 'signed', can_revert_sign: true }))

    fireEvent.click(screen.getByRole('button', { name: 'Откатить подписание приказа?' }))
    const dialogs = await screen.findAllByRole('dialog')
    const confirm = dialogs[dialogs.length - 1]!

    expect(within(confirm).queryByRole('textbox')).not.toBeInTheDocument()
    fireEvent.click(within(confirm).getByRole('button', { name: 'Откатить подписание приказа?' }))

    await waitFor(() => expect(api.revertSignOrder).toHaveBeenCalledWith(5))
  })
})
