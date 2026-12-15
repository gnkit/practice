import { fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { InstitutionsPage } from '@/features/orders/ui/InstitutionsPage'
import { AcademicYearPage } from './AcademicYearPage'

const mocks = vi.hoisted(() => ({
  rows: [] as Record<string, unknown>[],
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({
    user: { permissions: ['reference.view', 'reference.manage', 'orders.manage'] },
  }),
}))

vi.mock('../model/useReference', () => ({
  referenceKeys: (resource: string) => ['reference', resource],
  useReferenceList: () => ({
    rows: mocks.rows,
    meta: { current_page: 1, last_page: 1, per_page: 20, total: mocks.rows.length },
    isLoading: false,
    error: null,
    refetch: vi.fn(),
  }),
  useCreateReference: () => ({ mutateAsync: vi.fn() }),
  useUpdateReference: () => ({ mutateAsync: vi.fn() }),
  useDeleteReference: () => ({ mutateAsync: vi.fn(), isPending: false }),
}))

describe('reference date fields', () => {
  beforeEach(() => {
    mocks.rows = []
  })

  it('uses DateField in the academic year dialog and formats table dates', () => {
    mocks.rows = [
      {
        id: 1,
        name: '2025-2026',
        year: '2025-2026',
        starts_on: '2025-09-01',
        ends_on: '2026-08-31',
      },
    ]

    render(
      <MemoryRouter>
        <AcademicYearPage />
      </MemoryRouter>,
    )

    expect(screen.getByText('01.09.2025')).toBeInTheDocument()
    expect(screen.getByText('31.08.2026')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Добавить учебный год' }))

    expect(screen.getByLabelText('Начало')).toHaveAttribute('type', 'button')
    expect(document.querySelector('input[type="date"]')).toBeNull()
  })

  it('formats institution contract dates in the table', () => {
    mocks.rows = [
      {
        id: 1,
        name: 'Школа № 5',
        bin: null,
        region: null,
        address: null,
        contract_number: '17/2026',
        contract_starts_on: '2026-01-01',
        contract_ends_on: '2026-12-31',
        quota: 30,
        can_delete: true,
        created_at: null,
      },
    ]

    render(
      <MemoryRouter>
        <InstitutionsPage />
      </MemoryRouter>,
    )

    expect(screen.getByText('01.01.2026')).toBeInTheDocument()
    expect(screen.getByText('31.12.2026')).toBeInTheDocument()
  })
})
